<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CallReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_call_table_shows_setup_instead_of_server_error(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        \Illuminate\Support\Facades\Schema::drop('agent_calls');
        $this->actingAs($admin)->get('/reports/calls')->assertOk()
            ->assertSee('Call reports setup pending')->assertSee('CALL_REPORTS_SETUP.sql');
    }

    public function test_attempts_do_not_imply_connection_and_results_are_idempotent(): void
    {
        $team = Team::create(['name' => 'Call team']);
        $user = User::factory()->create(['team_id' => $team->id]);
        $other = User::factory()->create(['team_id' => $team->id]);
        $lead = Lead::create(['name' => 'Call customer', 'phone' => '9876543210', 'source' => 'WhatsApp', 'inquiry' => '', 'campaign' => '', 'team_id' => $team->id, 'assigned_user_id' => $user->id]);
        $this->actingAs($user);
        $url = '/leads/'.$lead->id.'/calls';
        $client = 'fixture-call-123456789';
        $this->postJson($url, ['client_id' => $client, 'dial_status' => 'DIALLED'])->assertOk();
        $this->postJson($url, ['client_id' => $client, 'dial_status' => 'DIALLED'])->assertOk();
        $this->assertDatabaseCount('agent_calls', 1);
        $this->assertNull(DB::table('agent_calls')->value('result'));
        $this->get('/reports/calls')->assertOk()->assertSee('Employee call reports');
        $this->actingAs($other)->patchJson($url.'/'.$client, ['result' => 'CONNECTED', 'duration_seconds' => 60, 'remarks' => 'Forbidden'])->assertNotFound();
        $this->actingAs($user);
        $this->patchJson($url.'/'.$client, ['result' => 'CONNECTED', 'remarks' => 'Needs duration'])->assertUnprocessable();
        $data = ['result' => 'CONNECTED', 'duration_seconds' => 125, 'remarks' => 'Discussed plots', 'outcome' => 'Interested'];
        $this->patchJson($url.'/'.$client, $data)->assertOk()->assertJson(['saved' => true]);
        $this->patchJson($url.'/'.$client, $data)->assertOk();
        $this->assertDatabaseCount('lead_activities', 1);
        $this->assertSame(125, DB::table('agent_calls')->value('duration_seconds'));
        $this->assertSame('Interested', $lead->fresh()->disposition);
        $this->get('/reports/calls?employee_id='.$other->id)->assertForbidden();
    }

    public function test_mobile_report_scopes_to_employee_and_dates(): void
    {
        $team = Team::create(['name' => 'Mobile calls']);
        $user = User::factory()->create(['team_id' => $team->id]);
        $other = User::factory()->create(['team_id' => $team->id]);
        $token = 'fixture-mobile-calls-token';
        \App\Models\MobileAccessToken::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $token), 'password_stamp' => hash('sha256', $user->password), 'device_name' => 'Fixture', 'expires_at' => now()->addDay()]);
        foreach ([[$user->id, 'CONNECTED',125,now()],[$user->id,null,null,now()],[$other->id,'CONNECTED',900,now()],[$user->id,'CONNECTED',500,now()->subDays(5)]] as $i => [$uid,$result,$seconds,$time]) {
            DB::table('agent_calls')->insert(['client_id' => 'fixture-mobile-call-'.$i,'user_id'=>$uid,'dial_status'=>'DIALLED','result'=>$result,'duration_seconds'=>$seconds,'started_at'=>$time,'completed_at'=>$result ? $time : null]);
        }
        $this->withToken($token)->getJson('/api/mobile/v1/call-reports')->assertOk()->assertJsonPath('summary.attempted',2)->assertJsonPath('summary.connected',1)->assertJsonPath('summary.unconfirmed',1);
        $this->withToken($token)->getJson('/api/mobile/v1/call-reports?employee_id='.$other->id)->assertForbidden();
    }
}
