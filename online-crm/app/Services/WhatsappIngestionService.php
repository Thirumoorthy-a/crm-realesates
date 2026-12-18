<?php

namespace App\Services;

use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\Lead;
use App\Models\User;
use App\Models\WhatsappMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WhatsappIngestionService
{
    public function process(int $eventId, int $attempt = 1, bool $convert = false): void
    {
        DB::transaction(function () use ($eventId, $attempt, $convert) {
            $event = IntegrationEvent::whereKey($eventId)->lockForUpdate()->firstOrFail();
            if ($event->status === 'PURGED' || ($event->status === 'PROCESSED' && ! $convert)) {
                return;
            }
            $account = IntegrationAccount::findOrFail($event->integration_account_id);
            if (! $account->is_active || $account->provider !== 'whatsapp') {
                throw new RuntimeException('WhatsApp account disabled.');
            }
            $payload = $event->payload;
            // Also protect jobs queued before the ads-only capture update.
            if (($payload['referral']['source_type'] ?? null) !== 'ad') {
                $event->update(['status' => 'PROCESSED', 'processed_at' => now(), 'error' => null]);

                return;
            }
            $phone = MobileNumber::normalize($payload['phone']);
            if (! $phone) {
                throw new RuntimeException('Invalid message sender.');
            }
            $sourceId = (string) ($payload['referral']['source_id'] ?? '');
            $routing = $sourceId !== '' ? ($account->settings['ad_routing'][$sourceId] ?? null) : null;
            // Exact referral IDs select the employee; unmatched/direct messages use the default.
            $executive = User::whereKey($routing['assigned_user_id'] ?? $account->assigned_user_id)->lockForUpdate()->first();
            $available = $executive?->is_active && $executive->is_available && $executive->team?->is_active && in_array($executive->role, ['member', 'sales_executive', 'team_leader', 'sales_manager'], true);
            $lead = Lead::whereIn('phone_normalized', MobileNumber::variants($phone))->lockForUpdate()->first();
            $body = $payload['body'] ?? '';
            $optOut = in_array(mb_strtoupper(trim($body)), ['STOP', 'UNSUBSCRIBE', 'CANCEL', 'STOP ALL'], true);
            $ad = ($payload['referral']['source_type'] ?? '') === 'ad';
            $qualifies = $ad;
            $created = false;
            $campaign = $ad ? DB::table('campaign_ad_mappings')->join('campaigns', 'campaigns.id', '=', 'campaign_ad_mappings.campaign_id')->where('campaign_ad_mappings.ad_id', $payload['referral']['source_id'] ?? '')->where('campaigns.source', 'WhatsApp')->value('campaigns.name') : null;
            $campaign = $routing['label'] ?? $campaign;
            if (! $lead && ! $optOut && $qualifies) {
                $hasCapacity = $available && $executive->assignedLeads()->whereNotIn('stage', ['CLOSED_WON', 'CLOSED_LOST', 'DISQUALIFIED'])->count() < $executive->assignment_capacity;
                $leadData = [
                    'name' => $payload['name'], 'phone' => '+'.$phone, 'phone_normalized' => $phone,
                    'source' => 'WhatsApp', 'campaign' => $campaign ?? '', 'inquiry' => mb_substr($body, 0, 5000),
                    'team_id' => $available ? $executive->team_id : null,
                ];
                $lead = $hasCapacity ? app(LeadIntakeService::class)->create($leadData, $executive)
                    : app(LeadIntakeService::class)->createUnassigned($leadData, $available ? 'WhatsApp employee capacity reached' : 'WhatsApp routing employee unavailable');
                $created = true;
                app(AuditService::class)->record('whatsapp.lead_created', $lead, ['account_id' => $account->id, 'ad_referred' => $ad]);
            }
            $key = hash('sha256', $payload['external_id']);
            $message = WhatsappMessage::firstOrCreate(['integration_account_id' => $account->id, 'external_key' => $key], [
                'external_id' => $payload['external_id'], 'lead_id' => $lead?->id,
                'customer_id' => $lead?->customer_id, 'phone' => $phone,
                'contact_name' => $payload['name'], 'type' => $payload['type'],
                'body' => $body, 'referral' => $payload['referral'] ?? [],
                'sent_at' => Carbon::createFromTimestamp($payload['timestamp'])->setTimezone(config('app.timezone')),
            ]);
            $linkingExisting = $lead && ! $message->lead_id;
            if ($linkingExisting) {
                $message->update(['lead_id' => $lead->id, 'customer_id' => $lead->customer_id]);
            }
            if (($message->wasRecentlyCreated || $linkingExisting) && $lead) {
                $metadata = ['channel' => 'WhatsApp', 'acquisition' => $ad ? 'Meta click-to-WhatsApp' : 'WhatsApp inbound', 'referral' => $payload['referral'] ?? []];
                // Follow-on messages do not each become another enquiry or lead.
                if ($created) {
                    DB::table('lead_enquiries')->where('lead_id', $lead->id)->update(['external_id' => $event->external_id, 'metadata' => json_encode($metadata)]);
                } elseif ($ad) {
                    DB::table('lead_enquiries')->insert(['lead_id' => $lead->id, 'source' => 'WhatsApp', 'campaign' => $campaign, 'external_id' => $event->external_id, 'metadata' => json_encode($metadata), 'created_at' => now(), 'updated_at' => now()]);
                }
                DB::table('lead_activities')->insert(['lead_id' => $lead->id, 'type' => 'whatsapp.received', 'remarks' => 'Inbound '.$payload['type'].' message #'.$message->id.($ad ? ' from an ad.' : '.'), 'created_at' => now()]);
                if ($optOut) {
                    DB::table('customers')->where('id', $lead->customer_id)->update(['whatsapp_opted_out_at' => now(), 'updated_at' => now()]);
                }
            }
            $event->update(['status' => 'PROCESSED', 'lead_id' => $lead?->id, 'attempts' => $attempt, 'processed_at' => now(), 'error' => null]);
            $account->update(['status' => 'RECEIVING']);
        }, 3);
    }
}
