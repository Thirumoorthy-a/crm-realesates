<?php

namespace Tests\Feature;

use App\Jobs\ProcessIntegrationEvent;
use App\Models\Branch;
use App\Models\Company;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AutomationAndChannelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_lead_form_key_deduplication_and_test_events_do_not_create_fake_leads(): void
    {
        $team = Team::create(['name' => 'Google team']);
        $user = User::factory()->create(['team_id' => $team->id]);
        $account = IntegrationAccount::create(['name' => 'Google fixture', 'provider' => 'google_ads', 'is_active' => true, 'assigned_user_id' => $user->id, 'credentials' => ['google_key' => 'fixture-google-key']]);
        $payload = ['lead_id' => 'g1', 'google_key' => 'wrong', 'campaign_id' => 123, 'user_column_data' => [['column_id' => 'FULL_NAME', 'string_value' => 'Google customer'], ['column_id' => 'PHONE_NUMBER', 'string_value' => '+919876543210']], 'is_test' => true];
        $url = '/webhooks/google-ads/'.$account->id;
        $this->postJson($url, $payload)->assertUnauthorized();
        Bus::fake([ProcessIntegrationEvent::class]);
        $payload['google_key'] = 'fixture-google-key';
        $this->postJson($url, $payload)->assertOk();
        $this->postJson($url, $payload)->assertOk();
        $event = IntegrationEvent::firstOrFail();
        $this->assertArrayNotHasKey('google_key', $event->payload);
        (new ProcessIntegrationEvent($event->id))->handle();
        $this->assertDatabaseCount('leads', 0);
        $this->assertSame('TEST_PROCESSED', $event->fresh()->status);
        $payload['is_test'] = false;
        $payload['lead_id'] = 'g2';
        $this->postJson($url, $payload)->assertOk();
        (new ProcessIntegrationEvent(IntegrationEvent::latest('id')->first()->id))->handle();
        $this->assertDatabaseHas('leads', ['name' => 'Google customer', 'source' => 'Google Ads']);
        $this->assertDatabaseCount('lead_assignments', 1);
        Bus::assertDispatchedTimes(ProcessIntegrationEvent::class, 2);
    }

    public function test_inactivity_reassignment_is_opt_in_and_audited_once(): void
    {
        User::factory()->create(['role' => 'admin']);
        $team = Team::create(['name' => 'Automation team']);
        $owner = User::factory()->create(['team_id' => $team->id]);
        $target = User::factory()->create(['team_id' => $team->id]);
        $lead = Lead::create(['source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $owner->id, 'team_id' => $team->id]);
        DB::table('leads')->where('id', $lead->id)->update(['updated_at' => now()->subDays(10)]);
        $this->artisan('crm:reassign-inactive')->assertSuccessful();
        $this->assertSame($owner->id, $lead->fresh()->assigned_user_id);
        Company::create(['name' => 'Company', 'assignment_settings' => ['inactivity_days' => 7, 'strategy' => 'round_robin']]);
        $this->artisan('crm:reassign-inactive')->assertSuccessful();
        $this->assertSame($target->id, $lead->fresh()->assigned_user_id);
        $this->artisan('crm:reassign-inactive')->assertSuccessful();
        $this->assertDatabaseCount('lead_assignments', 1);
    }

    public function test_only_super_admin_can_change_permissions_and_reception_can_route_walkins(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/permissions')->assertForbidden();
        $super = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($super)->get('/permissions')->assertOk();
        $role = DB::table('roles')->where('name', 'receptionist')->value('id');
        $create = DB::table('permissions')->where('name', 'lead.create')->value('id');
        $this->put('/permissions/'.$role, ['permission_ids' => [$create]])->assertRedirect();
        $branch = Branch::create(['name' => 'Reception branch', 'code' => 'REC']);
        $team = Team::create(['name' => 'Walkin team', 'branch_id' => $branch->id]);
        $executive = User::factory()->create(['team_id' => $team->id]);
        $reception = User::factory()->create(['role' => 'receptionist', 'branch_id' => $branch->id]);
        $this->actingAs($reception)->post('/leads', ['name' => 'Walkin visitor', 'phone' => '9876543210', 'source' => 'Walk-in', 'assignee_id' => $executive->id])->assertRedirect();
        $this->assertDatabaseHas('visitors', ['created_by' => $reception->id]);
        $this->assertDatabaseHas('leads', ['assigned_user_id' => $executive->id, 'created_by' => $reception->id]);
        $this->get('/visitors')->assertOk()->assertSee('Walkin visitor');
        $this->get('/followups')->assertForbidden();
    }
}
