<?php
namespace App\Console\Commands;
use App\Models\IntegrationEvent;
use App\Services\MetaLeadAttribution;
use Illuminate\Console\Command;
class RefreshMetaLeadNames extends Command
{
    protected $signature = 'crm:refresh-meta-lead-names';
    protected $description = 'Fill Page and Instant Form names for existing captured Meta leads';
    public function handle(MetaLeadAttribution $service): int
    {
        IntegrationEvent::whereNotNull('lead_id')->whereIn('integration_account_id', \App\Models\IntegrationAccount::where('provider', 'meta')->where('is_active', true)->select('id'))
            ->chunkById(100, function ($events) use ($service) { foreach ($events as $event) $service->enrich($event); });
        $this->info('Meta lead names refreshed where accessible.');
        return self::SUCCESS;
    }
}
