<?php

namespace Tests\Feature;

use App\Jobs\SendMobilePush;
use App\Models\FollowupTask;
use App\Models\Lead;
use App\Models\MobileAccessToken;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Models\Team;
use App\Models\User;
use App\Notifications\CrmNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MobileOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_saved_note_receipt_is_visible_in_mobile_and_website_history(): void
    {
        $user = $this->authUser();
        $lead = $this->lead($user);
        $this->postJson('/api/mobile/v1/leads/'.$lead->id.'/notes', ['outcome' => 'Interested', 'remarks' => 'Keep this customer note'])->assertOk()->assertJsonPath('saved', true)->assertJsonStructure(['activity_id']);
        $this->getJson('/api/mobile/v1/leads/'.$lead->id)->assertOk()->assertJsonPath('activities.data.0.remarks', 'Keep this customer note')->assertJsonPath('activities.data.0.recorded_by', $user->name);
        $this->actingAs($user)->get('/leads/'.$lead->id)->assertOk()->assertSee('Keep this customer note');
        $this->assertDatabaseHas('lead_activities', ['lead_id' => $lead->id, 'remarks' => 'Keep this customer note']);
        $this->assertDatabaseHas('leads', ['id' => $lead->id, 'disposition' => 'Interested']);
    }

    public function test_empty_note_is_rejected_without_creating_history(): void
    {
        $user = $this->authUser();
        $lead = $this->lead($user);
        $this->postJson('/api/mobile/v1/leads/'.$lead->id.'/notes', ['outcome' => 'Interested', 'remarks' => ''])->assertUnprocessable();
        $this->assertDatabaseCount('lead_activities', 0);
    }

    public function test_followup_cancellation_preserves_lead_and_removes_reminder(): void
    {
        Queue::fake();
        $user = $this->authUser();
        $lead = $this->lead($user);
        $this->postJson('/api/mobile/v1/followups', ['lead_id' => $lead->id, 'due_at' => now()->addDay()->toIso8601String(), 'type' => 'Call'])->assertCreated();
        $task = FollowupTask::firstOrFail();
        $this->patchJson('/api/mobile/v1/followups/'.$task->id, ['action' => 'cancel', 'expected_version' => $task->sync_version])->assertOk();
        $this->assertSame('CANCELLED', $task->fresh()->status);
        $this->getJson('/api/mobile/v1/reminders')->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('leads', ['id' => $lead->id]);
        $this->assertDatabaseHas('lead_activities', ['lead_id' => $lead->id, 'type' => 'followup.cancelled']);
    }

    public function test_site_visit_cancellation_preserves_customer_history(): void
    {
        Queue::fake();
        $user = $this->authUser();
        $lead = $this->lead($user);
        $project = Project::create(['name' => 'QA Garden', 'code' => 'QA-CANCEL', 'type' => 'Plots', 'is_active' => true]);
        $project->teams()->attach($user->team_id);
        $this->postJson('/api/mobile/v1/visits', ['lead_id' => $lead->id, 'project_id' => $project->id, 'scheduled_at' => now()->addDay()->toIso8601String()])->assertCreated();
        $visit = SiteVisit::firstOrFail();
        $this->patchJson('/api/mobile/v1/visits/'.$visit->id, ['status' => 'CANCELLED'])->assertOk();
        $this->assertSame('CANCELLED', $visit->fresh()->status);
        $this->getJson('/api/mobile/v1/reminders')->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('leads', ['id' => $lead->id]);
        $this->assertDatabaseHas('site_visits', ['id' => $visit->id, 'lead_id' => $lead->id]);
    }

    private function authUser(): User
    {
        $team = Team::create(['name' => 'Sales']);
        $user = User::factory()->create(['team_id' => $team->id]);
        $plain = 'fixture-mobile-token';
        MobileAccessToken::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $plain), 'password_stamp' => hash('sha256', $user->password), 'device_name' => 'Phone', 'expires_at' => now()->addDay()]);
        $this->withToken($plain);

        return $user;
    }

    private function lead(User $user): Lead
    {
        return Lead::create(['name' => 'Buyer', 'source' => 'Website', 'phone' => '9876501234', 'phone_normalized' => '919876501234', 'inquiry' => '', 'campaign' => '', 'email' => '', 'assigned_user_id' => $user->id, 'team_id' => $user->team_id]);
    }

    public function test_site_visit_creation_reschedule_completion_and_scope(): void
    {
        Queue::fake();
        $user = $this->authUser();
        $lead = $this->lead($user);
        $project = Project::create(['name' => 'Plots', 'code' => 'P1', 'type' => 'Plots', 'is_active' => true]);
        $project->teams()->attach($user->team_id);
        $this->postJson('/api/mobile/v1/visits', ['lead_id' => $lead->id, 'project_id' => $project->id, 'scheduled_at' => now()->addDay()->toIso8601String()])->assertCreated();
        $visit = SiteVisit::firstOrFail();
        $this->patchJson('/api/mobile/v1/visits/'.$visit->id, ['status' => 'SCHEDULED', 'scheduled_at' => now()->addDays(2)->toIso8601String()])->assertOk();
        $this->patchJson('/api/mobile/v1/visits/'.$visit->id, ['status' => 'COMPLETED'])->assertUnprocessable();
        $this->patchJson('/api/mobile/v1/visits/'.$visit->id, ['status' => 'COMPLETED', 'feedback' => 'Interested in east facing plot'])->assertOk();
        $this->assertSame('COMPLETED', $visit->fresh()->status);
        Queue::assertPushed(SendMobilePush::class, fn ($job) => $job->userId === $user->id && $job->data['kind'] === 'schedule_changed');
    }

    public function test_push_listener_queues_once_for_database_notification(): void
    {
        Queue::fake();
        $user = $this->authUser();
        $user->notifyNow(new CrmNotification('New lead assigned', '/leads/1'), ['database']);
        Queue::assertPushed(SendMobilePush::class, 1);
        Queue::assertPushed(SendMobilePush::class, fn ($job) => $job->userId === $user->id && $job->message === 'New lead assigned');
    }

    public function test_new_lead_and_repeat_preserve_customer_identity_and_record_notes(): void
    {
        Queue::fake();
        $user = $this->authUser();
        $data = ['name' => 'New Buyer', 'phone' => '9876501234', 'source' => 'Other'];
        $result = $this->postJson('/api/mobile/v1/leads', $data)->assertCreated();
        $id = $result->json('id');
        $this->postJson('/api/mobile/v1/leads', $data)->assertOk()->assertJsonPath('repeat', true)->assertJsonPath('id', $id);
        $this->assertDatabaseCount('leads', 1);
        $this->assertDatabaseCount('lead_enquiries', 2);
        $this->postJson('/api/mobile/v1/leads/'.$id.'/notes', ['remarks' => 'Asked to call tomorrow', 'outcome' => 'Call back requested'])->assertOk();
        $this->assertDatabaseHas('lead_activities', ['lead_id' => $id, 'outcome' => 'Call back requested']);
    }
}
