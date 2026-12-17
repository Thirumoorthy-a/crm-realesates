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

    public function test_employee_report_groups_calls_and_scopes_scheduled_work(): void
    {
        $user = User::factory()->create(['name' => 'Visible employee']);
        $other = User::factory()->create(['name' => 'Other employee']);
        $lead = Lead::create(['name' => 'Visible customer', 'phone' => '9876543210', 'source' => 'WhatsApp', 'inquiry' => '', 'campaign' => '', 'assigned_user_id' => $user->id]);
        $otherLead = Lead::create(['name' => 'Private customer', 'phone' => '9876543211', 'source' => 'WhatsApp', 'inquiry' => '', 'campaign' => '', 'assigned_user_id' => $other->id]);
        $project = \App\Models\Project::create(['code' => 'P1', 'name' => 'Project one', 'type' => 'Plot']);
        foreach ([[$user, $lead], [$other, $otherLead]] as [$employee, $customer]) {
            \App\Models\FollowupTask::create(['lead_id' => $customer->id, 'assigned_user_id' => $employee->id, 'due_at' => now()->subHour(), 'type' => 'Call', 'status' => 'PENDING']);
            \App\Models\SiteVisit::create(['lead_id' => $customer->id, 'project_id' => $project->id, 'assigned_user_id' => $employee->id, 'scheduled_at' => now()->addDay(), 'status' => 'SCHEDULED']);
            DB::table('agent_calls')->insert(['client_id' => 'report-call-'.$employee->id, 'user_id' => $employee->id, 'lead_id' => $customer->id, 'dial_status' => 'DIALLED', 'result' => 'CONNECTED', 'duration_seconds' => 125, 'started_at' => now(), 'completed_at' => now()]);
        }
        $this->actingAs($user)->get('/reports/calls')->assertOk()
            ->assertSee('Hourly call activity')->assertSee('Visible customer')->assertDontSee('Private customer')
            ->assertViewHas('hourly', fn ($rows) => $rows->count() === 1 && (int) $rows[0]->connected === 1 && (int) $rows[0]->talk_seconds === 125)
            ->assertViewHas('followupCounts', fn ($rows) => (int) $rows->get($user->id)->overdue === 1 && ! $rows->has($other->id))
            ->assertViewHas('visitCounts', fn ($rows) => (int) $rows->get($user->id)->upcoming === 1 && ! $rows->has($other->id));
    }

    public function test_daily_and_monthly_report_group_calls_in_the_selected_date_range(): void
    {
        $user = User::factory()->create();
        foreach (['2026-06-02 10:15:00', '2026-06-02 11:20:00', '2026-06-03 10:00:00'] as $index => $time) {
            DB::table('agent_calls')->insert(['client_id' => 'period-test-'.$index, 'user_id' => $user->id, 'dial_status' => 'DIALLED', 'started_at' => $time]);
        }
        $this->actingAs($user)->get('/reports/calls?period=daily&from=2026-06-01&to=2026-06-30')
            ->assertOk()->assertSee('Daily call activity')
            ->assertViewHas('hourly', fn ($rows) => $rows->count() === 2 && (int) $rows->firstWhere('hour_slot', '2026-06-02')->attempted === 2);
        $this->get('/reports/calls?period=monthly&from=2026-06-01&to=2026-06-30')
            ->assertOk()->assertSee('Monthly call activity')
            ->assertViewHas('hourly', fn ($rows) => $rows->count() === 1 && (int) $rows->first()->attempted === 3);
    }

    public function test_mobile_call_confirmation_and_lead_status_appear_on_website(): void
    {
        $team = Team::create(['name' => 'Mobile report team']);
        $manager = User::factory()->create(['role' => 'sales_manager', 'team_id' => $team->id, 'branch_id' => null]);
        $admin = User::factory()->create(['role' => 'admin']);
        $lead = Lead::create(['name' => 'Mobile call customer', 'phone' => '9876501234', 'source' => 'WhatsApp', 'inquiry' => '', 'campaign' => '', 'assigned_user_id' => $manager->id, 'team_id' => $team->id]);
        $plain = 'mobile-report-test-token';
        \App\Models\MobileAccessToken::create(['user_id' => $manager->id, 'token_hash' => hash('sha256', $plain), 'password_stamp' => hash('sha256', $manager->password), 'device_name' => 'Fixture', 'expires_at' => now()->addDay()]);
        $clientId = 'mobile-call-reference-1234';

        $this->withToken($plain)->postJson('/api/mobile/v1/leads/'.$lead->id.'/calls', ['client_id' => $clientId, 'dial_status' => 'DIALLED'])->assertOk();
        $this->patchJson('/api/mobile/v1/leads/'.$lead->id.'/calls/'.$clientId, ['result' => 'CONNECTED', 'duration_seconds' => 125, 'remarks' => 'Discussed property', 'outcome' => 'Interested'])->assertOk();
        $this->patchJson('/api/mobile/v1/leads/'.$lead->id.'/status', ['status' => 'Contacted'])->assertOk();

        $this->actingAs($admin)->get('/reports/calls?employee_id='.$manager->id)->assertOk()->assertSee('Mobile call customer')->assertSee('CONNECTED')->assertSee('00:02:05');
        $this->get('/leads/'.$lead->id)->assertOk()->assertSee('Contacted')->assertSee('Discussed property')->assertSee('Connected')->assertSee('00:02:05');
        $this->assertDatabaseHas('agent_calls', ['client_id' => $clientId, 'result' => 'CONNECTED', 'duration_seconds' => 125]);
    }
}
