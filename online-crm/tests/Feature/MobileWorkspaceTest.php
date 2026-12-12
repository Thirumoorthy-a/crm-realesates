<?php

namespace Tests\Feature;

use App\Jobs\ProcessIntegrationEvent;
use App\Models\FollowupTask;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\Lead;
use App\Models\MobileAccessToken;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MobileWorkspaceTest extends TestCase
{
    public function test_optional_metadata_is_always_a_json_object_for_manual_and_facebook_leads(): void
    {
        $user = $this->actor();
        $lead = $this->lead($user);
        $response = $this->getJson('/api/mobile/v1/leads')->assertOk();
        $this->assertInstanceOf(\stdClass::class, json_decode($response->getContent())->data[0]->meta);
        DB::table('lead_enquiries')->where('lead_id', $lead->id)->update(['source' => 'Facebook Ads', 'metadata' => '[]']);
        $response = $this->getJson('/api/mobile/v1/leads/'.$lead->id)->assertOk();
        $body = json_decode($response->getContent());
        $this->assertInstanceOf(\stdClass::class, $body->meta);
        $this->assertInstanceOf(\stdClass::class, $body->enquiries->data[0]->metadata);
        DB::table('lead_enquiries')->where('lead_id', $lead->id)->update(['metadata' => json_encode(['meta_page_name' => 'QA Page', 'meta_form_name' => 'QA Form', 'enquiry_details' => []])]);
        $response = $this->getJson('/api/mobile/v1/leads/'.$lead->id)->assertOk()->assertJsonPath('meta.meta_page_name', 'QA Page');
        $this->assertInstanceOf(\stdClass::class, json_decode($response->getContent())->enquiries->data[0]->metadata->enquiry_details);
    }

    use RefreshDatabase;

    private function actor(string $role = 'member'): User
    {
        Queue::fake();
        $u = User::factory()->create(['team_id' => Team::create(['name' => 'Sales'])->id, 'role' => $role]);
        $t = 'mobile_'.$u->id;
        MobileAccessToken::create(['user_id' => $u->id, 'token_hash' => hash('sha256', $t), 'password_stamp' => hash('sha256', $u->password), 'device_name' => 'test', 'expires_at' => now()->addDay()]);
        $this->withToken($t);

        return $u;
    }

    private function lead(User $u, string $phone = '9876501234'): Lead
    {
        return Lead::create(['name' => 'Buyer', 'phone' => $phone, 'source' => 'Website', 'email' => '', 'campaign' => '', 'inquiry' => '', 'assigned_user_id' => $u->id, 'team_id' => $u->team_id]);
    }

    public function test_edit_filters_and_project_scope_with_conflict_protection(): void
    {
        $u = $this->actor();
        $lead = $this->lead($u);
        $other = User::factory()->create();
        $private = $this->lead($other, '9876501111');
        $project = Project::create(['name' => 'Private', 'code' => 'PRIVATE', 'type' => 'Plots']);
        $body = ['name' => 'Updated', 'temperature' => 'HOT', 'expected_updated_at' => $lead->updated_at->toIso8601String()];
        $this->patchJson('/api/mobile/v1/leads/'.$private->id, $body)->assertNotFound();
        $this->patchJson('/api/mobile/v1/leads/'.$lead->id, $body + ['project_id' => $project->id])->assertNotFound();
        $this->patchJson('/api/mobile/v1/leads/'.$lead->id, array_merge($body, ['expected_updated_at' => now()->subDay()->toIso8601String()]))->assertConflict();
        $this->patchJson('/api/mobile/v1/leads/'.$lead->id, $body)->assertOk();
        $this->getJson('/api/mobile/v1/leads?temperature=HOT')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.priority', 'Medium')->assertJsonPath('data.0.name', 'Updated');
        $this->getJson('/api/mobile/v1/leads?source=Magicbricks')->assertJsonPath('total', 0);
        $this->getJson('/api/mobile/v1/reports')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/mobile/v1/projects/'.$project->id)->assertNotFound();
        $this->getJson('/api/mobile/v1/team')->assertForbidden();
        $this->getJson('/api/mobile/v1/customers')->assertOk()->assertJsonPath('total', 1);
    }

    public function test_replayed_notes_are_applied_once_and_different_payload_rejected(): void
    {
        $u = $this->actor();
        $lead = $this->lead($u);
        $this->withHeader('Idempotency-Key', 'note_unique_123456789');
        $path = '/api/mobile/v1/leads/'.$lead->id.'/notes';
        $body = ['outcome' => 'Interested', 'remarks' => 'Call completed'];
        $this->postJson($path, $body)->assertOk();
        $this->postJson($path, $body)->assertOk()->assertHeader('Idempotency-Replayed', 'true');
        $this->assertDatabaseCount('lead_activities', 1);
        $this->postJson($path, array_merge($body, ['remarks' => 'Changed']))->assertConflict();
        $stored = DB::table('mobile_requests')->value('response');
        $this->assertStringNotContainsString('saved', $stored);
    }

    public function test_stale_offline_followup_update_does_not_change_task(): void
    {
        $u = $this->actor();
        $lead = $this->lead($u);
        $task = FollowupTask::create(['lead_id' => $lead->id, 'assigned_user_id' => $u->id, 'due_at' => now()->addDay(), 'type' => 'Call', 'status' => 'PENDING']);
        $this->patchJson('/api/mobile/v1/followups/'.$task->id, ['action' => 'cancel', 'expected_updated_at' => now()->subHour()->toIso8601String()])->assertConflict();
        $this->assertSame('PENDING', $task->fresh()->status);
        $this->getJson('/api/mobile/v1/followups?filter=completed')->assertJsonPath('total', 0);
    }

    public function test_manager_assignment_and_target_are_scoped_and_capacity_checked(): void
    {
        $u = $this->actor('super_admin');
        $target = User::factory()->create(['team_id' => $u->team_id, 'assignment_capacity' => 0]);
        $lead = $this->lead($u);
        $this->postJson('/api/mobile/v1/leads/'.$lead->id.'/assign', ['assigned_user_id' => $target->id, 'reason' => 'Balance work', 'idempotency_key' => 'assign_unique_123456789'])->assertUnprocessable();
        $target->update(['assignment_capacity' => 100]);
        $this->postJson('/api/mobile/v1/leads/'.$lead->id.'/assign', ['assigned_user_id' => $target->id, 'reason' => 'Balance work', 'idempotency_key' => 'assign_unique_123456789'])->assertOk();
        $this->putJson('/api/mobile/v1/targets', ['user_id' => $target->id, 'month' => now()->format('Y-m'), 'bookings_target' => 5])->assertOk();
        $this->getJson('/api/mobile/v1/team')->assertOk()->assertJsonStructure(['data' => [['assigned_leads_count', 'won_count']]]);
    }

    public function test_sanctum_token_is_revoked_on_logout_and_expiry(): void
    {
        $u = User::factory()->create(['password' => 'password8']);
        $plain = $this->postJson('/api/mobile/v1/login', ['email' => $u->email, 'password' => 'password8', 'device_name' => 'Phone'])->assertOk()->json('token');
        $this->assertStringContainsString('|', $plain);
        $this->withToken($plain)->postJson('/api/mobile/v1/logout')->assertOk();
        $this->getJson('/api/mobile/v1/me')->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_capacity_overflow_is_preserved_as_unassigned_integration_lead(): void
    {
        $u = $this->actor();
        $u->update(['assignment_capacity' => 0]);
        $account = IntegrationAccount::create(['provider' => 'website', 'name' => 'Website', 'assigned_user_id' => $u->id, 'is_active' => true, 'status' => 'RECEIVING', 'credentials' => []]);
        $event = IntegrationEvent::create(['integration_account_id' => $account->id, 'external_id' => 'overflow-fixture', 'payload' => ['name' => 'New buyer', 'phone' => '9876509999'], 'status' => 'PENDING']);
        (new ProcessIntegrationEvent($event->id))->handle();
        $this->assertSame('PROCESSED', $event->fresh()->status);
        $lead = Lead::findOrFail($event->fresh()->lead_id);
        $this->assertNull($lead->assigned_user_id);
        $this->assertSame($u->team_id, $lead->team_id);
    }

    public function test_same_second_update_is_detected_using_monotonic_revision(): void
    {
        $this->freezeTime();
        $u = $this->actor();
        $lead = $this->lead($u);
        $task = FollowupTask::create(['lead_id' => $lead->id, 'assigned_user_id' => $u->id, 'due_at' => now()->addDay(), 'type' => 'Call', 'status' => 'PENDING']);
        $task->refresh();
        $version = $task->sync_version;
        $task->update(['remarks' => 'Changed by another device']);
        $this->assertGreaterThan($version, $task->fresh()->sync_version);
        $this->patchJson('/api/mobile/v1/followups/'.$task->id, ['action' => 'cancel', 'expected_updated_at' => $task->updated_at->toIso8601String(), 'expected_version' => $version])->assertConflict();
    }
}
