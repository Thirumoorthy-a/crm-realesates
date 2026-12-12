<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\FollowupTask;
use App\Models\User;
use App\Notifications\CrmNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RemindFollowups extends Command
{
    protected $signature = 'crm:remind-followups';

    protected $description = 'Send due task notifications and escalate overdue follow-ups once';

    public function handle(): int
    {
        FollowupTask::where('status', 'PENDING')->where('due_at', '<=', now())->where(function ($q) {
            $q->whereNull('reminded_at')->orWhereNull('escalated_at');
        })->orderBy('id')->chunkById(100, function ($tasks) {
            foreach ($tasks as $candidate) {
                DB::transaction(function () use ($candidate) {
                    $task = FollowupTask::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
                    if ($task->status !== 'PENDING') {
                        return;
                    }
                    if (! $task->reminded_at) {
                        $task->assignee->notify(new CrmNotification('Follow-up due for '.$task->lead->lead_number, '/followups?queue=overdue'));
                        $task->forceFill(['reminded_at' => now()])->save();
                    }
                    $sla = Company::find(1)?->notification_settings['overdue_sla_hours'] ?? config('crm.overdue_sla_hours', 24);
                    if (! $task->escalated_at && $task->due_at->lte(now()->subHours($sla))) {
                        $leader = User::find($task->lead->team?->leader_id);
                        if ($leader?->is_active) {
                            $leader->notify(new CrmNotification('Overdue follow-up escalation: '.$task->lead->lead_number, '/followups?queue=overdue'));
                            $task->forceFill(['escalated_at' => now()])->save();
                        }
                    }
                });
            }
        });
        $this->info('Follow-up reminders processed.');

        return self::SUCCESS;
    }
}
