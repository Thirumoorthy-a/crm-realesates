<?php

namespace App\Services;

use App\Models\FollowupTask;
use App\Models\Lead;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FollowupService
{
    public function schedule(Lead $lead, array $data, User $actor): FollowupTask
    {
        return DB::transaction(function () use ($lead, $data, $actor) {
            $locked = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            if (! $locked->assigned_user_id) {
                throw ValidationException::withMessages(['lead_id' => 'Assign this lead before scheduling a follow-up.']);
            }
            $task = FollowupTask::create($data + ['lead_id' => $locked->id, 'assigned_user_id' => $locked->assigned_user_id]);
            $this->history($task, $actor, 'followup.scheduled', null, $data['remarks'] ?? null);

            return $task;
        });
    }

    public function transition(FollowupTask $task, array $data, User $actor): void
    {
        DB::transaction(function () use ($task, $data, $actor) {
            $task = FollowupTask::whereKey($task->id)->lockForUpdate()->firstOrFail();
            if (isset($data['expected_version'])) {
                abort_unless((int) $data['expected_version'] === (int) $task->sync_version, 409, 'Task changed. Reload before trying again.');
            }
            if (! empty($data['expected_updated_at'])) {
                abort_unless(Carbon::parse($data['expected_updated_at'])->equalTo($task->updated_at), 409, 'This task changed. Reload before trying again.');
            }
            if ($task->status !== 'PENDING') {
                throw ValidationException::withMessages(['status' => 'Completed or cancelled tasks cannot be changed.']);
            }
            if ($data['action'] === 'reschedule') {
                $previous = $task->due_at->toIso8601String();
                $task->update(['due_at' => $data['due_at']]);
                $this->history($task, $actor, 'followup.rescheduled', null, 'Previous due: '.$previous.'. New due: '.$task->due_at->toIso8601String().'. '.($data['remarks'] ?? ''));

                return;
            }
            $complete = $data['action'] === 'complete';
            $task->update(['status' => $complete ? 'COMPLETED' : 'CANCELLED', 'completed_at' => $complete ? now() : null]);
            if ($complete) {
                $task->lead->forceFill(['disposition' => $data['outcome'] ?? null])->save();
            }
            $this->history($task, $actor, $complete ? 'followup.completed' : 'followup.cancelled', $data['outcome'] ?? null, $data['remarks'] ?? null);
            if ($complete && ! empty($data['next_due_at'])) {
                $next = FollowupTask::create(['lead_id' => $task->lead_id, 'assigned_user_id' => $task->assigned_user_id, 'due_at' => $data['next_due_at'], 'type' => $task->type]);
                $this->history($next, $actor, 'followup.scheduled', null, 'Scheduled after task #'.$task->id);
            }
        });
    }

    private function history(FollowupTask $task, User $actor, string $type, ?string $outcome, ?string $remarks): void
    {
        DB::table('lead_activities')->insert(['lead_id' => $task->lead_id, 'user_id' => $actor->id, 'followup_task_id' => $task->id, 'type' => $type, 'outcome' => $outcome, 'remarks' => $remarks, 'created_at' => now()]);
    }
}
