<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Lead;
use App\Models\User;
use App\Services\DistributionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReassignInactiveLeads extends Command
{
    protected $signature = 'crm:reassign-inactive';

    protected $description = 'Reassign inactive open leads only when enabled in company settings';

    public function handle(DistributionService $service): int
    {
        $settings = Company::find(1)?->assignment_settings ?? [];
        $days = (int) ($settings['inactivity_days'] ?? 0);
        if ($days < 1) {
            $this->info('Inactivity reassignment is disabled.');

            return self::SUCCESS;
        }
        $actor = User::whereIn('role', ['super_admin', 'admin'])->where('is_active', true)->orderBy('id')->first();
        if (! $actor) {
            $this->error('An active administrator is required for audited automation.');

            return self::FAILURE;
        }
        $cutoff = now()->subDays($days);
        $leads = Lead::whereNotNull('team_id')->whereNotIn('stage', ['CLOSED_WON', 'CLOSED_LOST', 'DISQUALIFIED'])->where('updated_at', '<', $cutoff)->whereNotIn('id', DB::table('lead_activities')->where('created_at', '>=', $cutoff)->where('type', '!=', 'whatsapp.received')->select('lead_id'))->with('team')->orderBy('id')->limit(100)->get();
        foreach ($leads as $lead) {
            try {
                DB::transaction(function () use ($lead, $actor, $settings, $cutoff, $service) {
                    $lead = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
                    if ($lead->updated_at->gte($cutoff) || in_array($lead->stage, ['CLOSED_WON', 'CLOSED_LOST', 'DISQUALIFIED'], true) || DB::table('lead_activities')->where('lead_id', $lead->id)->where('created_at', '>=', $cutoff)->where('type', '!=', 'whatsapp.received')->exists()) {
                        return;
                    }
                    $service->distribute($lead, $lead->team, $actor, $settings['strategy'] ?? 'round_robin', 'inactivity:'.$lead->id.':'.$lead->updated_at->timestamp, true);
                }, 3);
            } catch (ValidationException $exception) {
                $this->warn('Lead #'.$lead->id.' skipped: no eligible capacity or project route.');
            }
        }

        return self::SUCCESS;
    }
}
