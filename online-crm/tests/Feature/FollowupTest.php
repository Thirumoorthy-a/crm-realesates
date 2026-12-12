<?php

namespace Tests\Feature;

use App\Models\FollowupTask;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FollowupTest extends TestCase
{
    use RefreshDatabase;

    public function test_followup_completion_preserves_history_and_cannot_be_rewritten(): void
    {
        $user = User::factory()->create();
        $lead = Lead::create(['name' => 'Customer', 'source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $user->id]);
        $this->actingAs($user)->post('/followups', ['lead_id' => $lead->id, 'due_at' => now()->addDay()->format('Y-m-d H:i:s'), 'type' => 'Call'])->assertRedirect();
        $task = FollowupTask::firstOrFail();
        $this->put('/followups/'.$task->id, ['action' => 'complete', 'outcome' => 'Interested', 'remarks' => 'Wants a visit', 'next_due_at' => now()->addDays(2)->format('Y-m-d H:i:s')])->assertRedirect();
        $this->assertDatabaseHas('followup_tasks', ['id' => $task->id, 'status' => 'COMPLETED']);
        $this->assertDatabaseCount('followup_tasks', 2);
        $this->assertDatabaseHas('lead_activities', ['type' => 'followup.completed', 'outcome' => 'Interested', 'remarks' => 'Wants a visit']);
        $this->put('/followups/'.$task->id, ['action' => 'cancel'])->assertSessionHasErrors('status');
        $this->assertDatabaseCount('lead_activities', 3);
        $this->get('/followups?queue=all&lead_id='.$lead->id)->assertOk()->assertSee('Wants a visit');
    }

    public function test_foreign_lead_tasks_are_hidden_and_cannot_be_changed(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $lead = Lead::create(['name' => 'Private enquiry', 'source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $owner->id]);
        $task = FollowupTask::create(['lead_id' => $lead->id, 'assigned_user_id' => $owner->id, 'type' => 'Call', 'due_at' => now()->subHour()]);
        $this->actingAs($other)->get('/followups?queue=overdue')->assertOk()->assertDontSee('Private enquiry');
        $this->post('/followups', ['lead_id' => $lead->id, 'due_at' => now()->addDay()->toDateTimeString(), 'type' => 'Call'])->assertNotFound();
        $this->put('/followups/'.$task->id, ['action' => 'cancel'])->assertForbidden();
        $this->actingAs($owner)->get('/followups?queue=overdue')->assertSee('Private enquiry')->assertSee('OVERDUE');
    }

    public function test_rescheduling_is_recorded_and_cancelled_tasks_leave_the_pending_queue(): void
    {
        $user = User::factory()->create();
        $lead = Lead::create(['name' => 'Reschedule customer', 'source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $user->id]);
        $task = FollowupTask::create(['lead_id' => $lead->id, 'assigned_user_id' => $user->id, 'type' => 'Call', 'due_at' => now()->subHour()]);
        $this->actingAs($user)->put('/followups/'.$task->id, ['action' => 'reschedule', 'due_at' => now()->addDay()->toDateTimeString()])->assertRedirect();
        $this->assertDatabaseHas('lead_activities', ['type' => 'followup.rescheduled']);
        $this->get('/followups?queue=overdue')->assertDontSee('OVERDUE');
        $this->put('/followups/'.$task->id, ['action' => 'cancel'])->assertRedirect();
        $this->assertDatabaseHas('followup_tasks', ['id' => $task->id, 'status' => 'CANCELLED']);
    }
}
