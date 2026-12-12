<?php

namespace App\Console\Commands;

use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\WhatsappMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PurgeWhatsappMessages extends Command
{
    protected $signature = 'crm:purge-whatsapp';

    protected $description = 'Apply each WhatsApp account\'s configured message retention policy';

    public function handle(): int
    {
        IntegrationAccount::where('provider', 'whatsapp')->each(function ($account) {
            $cutoff = now()->subDays((int) ($account->settings['retention_days'] ?? 90));
            WhatsappMessage::where('integration_account_id', $account->id)->where('sent_at', '<', $cutoff)->delete();
            IntegrationEvent::where('integration_account_id', $account->id)->where('created_at', '<', $cutoff)->where('status', '!=', 'PURGED')->eachById(function ($candidate) {
                DB::transaction(function () use ($candidate) {
                    $event = IntegrationEvent::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
                    $event->update(['payload' => [], 'status' => 'PURGED', 'error' => null]);
                });
            });
        });
        $this->info('WhatsApp message retention applied. CRM customer and lead records are retained separately.');

        return self::SUCCESS;
    }
}
