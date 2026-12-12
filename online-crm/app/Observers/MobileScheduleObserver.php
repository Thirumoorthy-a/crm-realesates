<?php

namespace App\Observers;

use App\Jobs\SendMobilePush;
use App\Models\FollowupTask;
use App\Models\SiteVisit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MobileScheduleObserver
{
    public function updating(FollowupTask|SiteVisit $record): void
    {
        if ($record instanceof FollowupTask && Schema::hasColumn('followup_tasks', 'sync_version')) {
            $record->forceFill(['sync_version' => DB::raw('sync_version + 1')]);
        }
    }

    public function saved(FollowupTask|SiteVisit $record): void
    {
        $followup = $record instanceof FollowupTask;
        $kind = $followup ? 'followup' : 'visit';
        $field = $followup ? 'due_at' : 'scheduled_at';
        $payload = ['kind' => 'schedule_changed', 'reminder_kind' => $kind, 'record_id' => $record->id, 'lead_id' => $record->lead_id, 'due_at' => $record->{$field}->toIso8601String(), 'active' => $record->status === ($followup ? 'PENDING' : 'SCHEDULED') ? '1' : '0'];
        if ($record->assigned_user_id) {
            SendMobilePush::dispatch($record->assigned_user_id, $payload);
        }
        if ($record->wasChanged('assigned_user_id') && $record->getOriginal('assigned_user_id')) {
            SendMobilePush::dispatch((int) $record->getOriginal('assigned_user_id'), array_replace($payload, ['active' => '0']));
        }
    }
}
