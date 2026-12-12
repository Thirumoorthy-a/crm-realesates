<?php

namespace App\Console\Commands;

use App\Models\SiteVisit;
use App\Notifications\CrmNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RemindSiteVisits extends Command
{
    protected $signature = 'crm:remind-visits';

    protected $description = 'Notify assigned executives about visits due within 24 hours once';

    public function handle(): int
    {
        SiteVisit::where('status', 'SCHEDULED')->whereNull('reminded_at')->whereBetween('scheduled_at', [now(), now()->addDay()])->eachById(function ($candidate) {
            DB::transaction(function () use ($candidate) {
                $visit = SiteVisit::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
                if ($visit->status !== 'SCHEDULED' || $visit->reminded_at) {
                    return;
                }
                if (! $visit->assignee?->is_active) {
                    return;
                }
                $visit->assignee->notify(new CrmNotification('Site visit reminder: '.$visit->lead->lead_number, '/visits'));
                $visit->forceFill(['reminded_at' => now()])->save();
            });
        });

        return self::SUCCESS;
    }
}
