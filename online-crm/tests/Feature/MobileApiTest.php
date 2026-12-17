<?php

namespace Tests\Feature;

use App\Models\FollowupTask;
use App\Models\Lead;
use App\Models\MobileAccessToken;
use App\Models\Team;
use App\Models\User;
use App\Notifications\CrmNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_using_token_does_not_shorten_its_expiry(): void
    {
        $user = User::factory()->create();
        $plain = $this->token($user);
        $before = MobileAccessToken::firstOrFail()->expires_at->toIso8601String();
        $this->withToken($plain)->getJson('/api/mobile/v1/me')->assertOk();
        $this->getJson('/api/mobile/v1/me')->assertOk();
        $this->assertSame($before, MobileAccessToken::firstOrFail()->expires_at->toIso8601String());
    }

    private function token(User $user): string
    {
        $plain = str_repeat('a', 40).$user->id;
        MobileAccessToken::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $plain), 'password_stamp' => hash('sha256', $user->password), 'device_name' => 'Test', 'expires_at' => now()->addDay()]);

        return $plain;
    }

    private function lead(User $user, string $name): Lead
    {
        return Lead::create(['name' => $name, 'phone' => '9876501234', 'source' => 'Website', 'inquiry' => '', 'campaign' => '', 'email' => '', 'assigned_user_id' => $user->id, 'team_id' => $user->team_id]);
    }

    public function test_login_uses_hashed_expiring_tokens_and_disabled_accounts_fail(): void
    {
        $user = User::factory()->create(['password' => 'password8']);
        $result = $this->postJson('/api/mobile/v1/login', ['email' => $user->email, 'password' => 'password8', 'device_name' => 'Phone'])->assertOk();
        $plain = $result->json('token');
        $this->assertDatabaseHas('mobile_access_tokens', ['token_hash' => hash('sha256', $plain)]);
        $this->assertStringNotContainsString($plain, DB::table('mobile_access_tokens')->value('token_hash'));
        $this->withToken($plain)->getJson('/api/mobile/v1/me')->assertOk()->assertJsonPath('user.id', $user->id);
        $user->update(['is_active' => false]);
        $this->withToken($plain)->getJson('/api/mobile/v1/me')->assertUnauthorized();
    }

    public function test_scoping_status_validation_and_password_revocation(): void
    {
        Queue::fake();
        $team = Team::create(['name' => 'Sales']);
        $user = User::factory()->create(['team_id' => $team->id]);
        $other = User::factory()->create(['team_id' => $team->id]);
        $own = $this->lead($user, 'My Buyer');
        $private = $this->lead($other, 'Other Buyer');
        $token = $this->token($user);
        $this->withToken($token)->getJson('/api/mobile/v1/leads')->assertOk()->assertSee('My Buyer')->assertDontSee('Other Buyer');
        $this->getJson('/api/mobile/v1/leads/'.$private->id)->assertNotFound();
        $this->patchJson('/api/mobile/v1/leads/'.$private->id.'/status', ['status' => 'Won'])->assertNotFound();
        $this->patchJson('/api/mobile/v1/leads/'.$own->id.'/status', ['status' => 'Lost'])->assertUnprocessable();
        $this->patchJson('/api/mobile/v1/leads/'.$own->id.'/status', ['status' => 'Contacted'])->assertOk();
        $this->assertSame('CONTACTED', $own->fresh()->stage);
        $user->update(['password' => 'changed-password8']);
        $this->getJson('/api/mobile/v1/me')->assertUnauthorized();
    }

    public function test_sales_manager_can_access_directly_assigned_leads_without_branch_access(): void
    {
        $team = Team::create(['name' => 'Manager team']);
        $manager = User::factory()->create(['role' => 'sales_manager', 'team_id' => $team->id, 'branch_id' => null]);
        $other = User::factory()->create(['team_id' => $team->id]);
        $own = $this->lead($manager, 'Direct assignment');
        $private = Lead::create(['name' => 'Another assignment', 'phone' => '9876501235', 'source' => 'Website', 'inquiry' => '', 'campaign' => '', 'email' => '', 'assigned_user_id' => $other->id, 'team_id' => $team->id]);
        $token = $this->token($manager);

        $this->withToken($token)->getJson('/api/mobile/v1/leads')->assertOk()->assertSee('Direct assignment')->assertDontSee('Another assignment');
        $this->getJson('/api/mobile/v1/leads/'.$own->id)->assertOk()->assertJsonPath('id', $own->id);
        $this->getJson('/api/mobile/v1/leads/'.$private->id)->assertNotFound();
    }

    public function test_reminders_reschedule_ack_and_task_completion_are_separate(): void
    {
        Queue::fake();
        $team = Team::create(['name' => 'Sales']);
        $user = User::factory()->create(['team_id' => $team->id]);
        $lead = $this->lead($user, 'Buyer');
        $token = $this->token($user);
        $this->withToken($token)->postJson('/api/mobile/v1/followups', ['lead_id' => $lead->id, 'due_at' => now()->addHour()->utc()->toIso8601String(), 'type' => 'Call'])->assertCreated();
        $task = FollowupTask::firstOrFail();
        $this->assertEqualsWithDelta(now()->addHour()->timestamp, $task->due_at->timestamp, 2);
        $due = $task->due_at->toIso8601String();
        $this->getJson('/api/mobile/v1/reminders')->assertJsonCount(1, 'data');
        $this->postJson('/api/mobile/v1/reminders/ack', ['kind' => 'followup', 'id' => $task->id, 'due_at' => $due, 'response' => 'ok'])->assertOk();
        $this->assertSame('PENDING', $task->fresh()->status);
        $this->getJson('/api/mobile/v1/reminders')->assertJsonCount(0, 'data');
        $this->patchJson('/api/mobile/v1/followups/'.$task->id, ['action' => 'reschedule', 'due_at' => now()->addHours(2)->toIso8601String()])->assertOk();
        $this->getJson('/api/mobile/v1/reminders')->assertJsonCount(1, 'data');
        $this->patchJson('/api/mobile/v1/followups/'.$task->id, ['action' => 'complete', 'outcome' => 'Interested'])->assertOk();
        $this->getJson('/api/mobile/v1/reminders')->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('lead_activities', ['lead_id' => $lead->id, 'type' => 'followup.completed']);
    }

    public function test_only_admin_can_broadcast_and_tokens_are_revoked_on_logout(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $token = $this->token($user);
        $this->withToken($token)->postJson('/api/mobile/v1/announcements', ['message' => 'Hi'])->assertForbidden();
        $admin = User::factory()->create(['role' => 'admin']);
        $adminToken = $this->token($admin);
        $this->withToken($adminToken)->postJson('/api/mobile/v1/announcements', ['message' => 'Team meeting'])->assertAccepted();
        Notification::assertSentTo($user, CrmNotification::class);
        $this->postJson('/api/mobile/v1/logout')->assertOk();
        $this->getJson('/api/mobile/v1/me')->assertUnauthorized();
    }

    public function test_device_tokens_are_private_and_notifications_are_scoped(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $token = $this->token($user);
        $other->notifyNow(new CrmNotification('Private other notice', '/notifications'), ['database']);
        $this->withToken($token)->putJson('/api/mobile/v1/device', ['push_token' => 'fixture-push-token', 'notifications_enabled' => true])->assertOk();
        $this->assertStringNotContainsString('fixture-push-token', DB::table('mobile_access_tokens')->value('push_token'));
        $this->getJson('/api/mobile/v1/notifications')->assertJsonCount(0, 'data');
    }
}
