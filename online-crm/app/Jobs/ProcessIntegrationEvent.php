<?php

namespace App\Jobs;

use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\Lead;
use App\Models\User;
use App\Notifications\CrmNotification;
use App\Services\AuditService;
use App\Services\LeadImportService;
use App\Services\LeadIntakeService;
use App\Services\MetaLeadAttribution;
use App\Services\MobileNumber;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class ProcessIntegrationEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $eventId)
    {
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return [30, 120, 600];
    }

    private function hydrateMetaLead(): void
    {
        $event = IntegrationEvent::findOrFail($this->eventId);
        $account = IntegrationAccount::findOrFail($event->integration_account_id);
        if ($account->provider !== 'meta' || isset($event->payload['phone'])) {
            return;
        }
        $response = Http::timeout(15)->withToken($account->credentials['page_access_token'] ?? '')
            ->get('https://graph.facebook.com/v21.0/'.$event->external_id, ['fields' => 'created_time,ad_id,form_id,campaign_name,platform,field_data']);
        if (! $response->successful()) {
            $code = (int) $response->json('error.code', 0);
            $subcode = (int) $response->json('error.error_subcode', 0);
            $hint = match ($code) {
                190 => 'Page token is invalid or expired. Replace the token for this Page in the CRM.',
                10, 200 => 'Check leads_retrieval permission and Leads Access for this Page, user and app.',
                100 => 'Lead ID is unavailable, inaccessible, or a requested field is unsupported. Test a fresh lead with the correct Page token.',
                4, 17, 32, 613 => 'Meta rate limit reached. Wait before retrying.',
                default => 'Meta rejected lead retrieval. Check the Page token, lead access and API response code.',
            };
            // Never include Meta's raw response, which can contain private data.
            throw new RuntimeException("Meta lead fetch failed (HTTP {$response->status()}, code {$code}, subcode {$subcode}): {$hint}", 93001);
        }
        $fields = collect($response->json('field_data', []))->mapWithKeys(fn ($f) => [strtolower((string) ($f['name'] ?? '')) => trim((string) ($f['values'][0] ?? ''))]);
        $name = $fields->get('full_name') ?: trim($fields->get('first_name', '').' '.$fields->get('last_name', ''));
        $phone = $fields->get('phone_number') ?: $fields->get('phone');
        $extra = $fields->except(['full_name', 'first_name', 'last_name', 'phone_number', 'phone', 'email'])->filter()->map(fn ($v, $k) => "$k: $v")->implode('; ');
        $event->update(['payload' => $event->payload + [
            'name' => $name ?: (string) $phone,
            'phone' => $phone,
            'email' => $fields->get('email') ?: null,
            'form_id' => (string) $response->json('form_id', $event->payload['form_id'] ?? ''),
            'meta_submitted_at' => (string) $response->json('created_time', ''),
            'campaign' => (string) $response->json('campaign_name', ''),
            'inquiry' => mb_substr($extra, 0, 1500),
            'source' => $response->json('platform') === 'ig' ? 'Instagram' : 'Facebook Ads',
        ]]);
    }

    public function handle(): void
    {
        $existing = IntegrationEvent::find($this->eventId);
        if (! $existing || in_array($existing->status, ['PROCESSED', 'TEST_PROCESSED', 'PURGED'], true)) {
            return;
        }
        $this->hydrateMetaLead();
        app(MetaLeadAttribution::class)->enrich(IntegrationEvent::findOrFail($this->eventId));
        DB::transaction(function () {
            $event = IntegrationEvent::whereKey($this->eventId)->lockForUpdate()->firstOrFail();
            if (in_array($event->status, ['PROCESSED', 'TEST_PROCESSED', 'PURGED'], true)) {
                return;
            }
            $account = IntegrationAccount::findOrFail($event->integration_account_id);
            if (! $account->is_active || ! in_array($account->provider, ['website', 'google_ads', 'meta', 'email', 'portal'], true)) {
                throw new RuntimeException('Integration unavailable.');
            }
            if ($account->provider === 'google_ads' && ($event->payload['is_test'] ?? false)) {
                $event->update(['status' => 'TEST_PROCESSED', 'processed_at' => now(), 'attempts' => $this->attempts()]);
                $account->update(['status' => 'TEST_RECEIVED']);

                return;
            }
            $source = match ($account->provider) {
                'portal' => $account->settings['portal'] ?? 'Other',
                'google_ads' => 'Google Ads',
                'meta', 'email' => $event->payload['source'] ?? 'Other',
                default => 'Website',
            };
            $user = User::whereKey($account->assigned_user_id)->lockForUpdate()->first();
            if (! $user?->is_active || ! $user->is_available || ! $user->team?->is_active) {
                throw new RuntimeException('Integration executive unavailable.');
            }
            $payload = $event->payload;
            $enquiryMetadata = ($payload['metadata'] ?? []) + collect($payload)->only(['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid'])->all();
            $enquiryMetadata['enquiry_details'] = collect($payload)->only(['name', 'phone', 'email', 'inquiry'])->all();
            if ($account->provider === 'meta') {
                $enquiryMetadata['meta_submitted_at'] = $payload['meta_submitted_at'] ?? null;
                $enquiryMetadata['meta_ad_id'] = $payload['ad_id'] ?? null;
            }
            $phone = app(LeadImportService::class)->normalizePhone($payload['phone']);
            if (! $phone) {
                throw new RuntimeException('Invalid mobile number.');
            }
            $lead = Lead::whereIn('phone_normalized', MobileNumber::variants($phone))->lockForUpdate()->first();
            if (! $lead) {
                $leadData = ['name' => $payload['name'], 'phone' => $payload['phone'], 'phone_normalized' => $phone, 'email' => $payload['email'] ?? '', 'source' => $source, 'campaign' => $payload['campaign'] ?? $payload['utm_campaign'] ?? '', 'inquiry' => $payload['inquiry'] ?? '', 'team_id' => $user->team_id];
                if ($user->assignedLeads()->whereNotIn('stage', ['CLOSED_WON', 'CLOSED_LOST', 'DISQUALIFIED'])->count() >= $user->assignment_capacity) {
                    $lead = Lead::create($leadData + ['assigned_user_id' => null]);
                    app(AuditService::class)->record('lead.unassigned_capacity', $lead, ['origin' => 'integration']);
                    foreach (User::where('is_active', true)->whereIn('role', ['super_admin', 'admin'])->get() as $manager) {
                        $manager->notify(new CrmNotification('Lead awaiting assignment: '.$lead->lead_number, '/leads/'.$lead->id));
                    }
                } else {
                    $lead = app(LeadIntakeService::class)->create($leadData, $user);
                }
                DB::table('lead_enquiries')->where('lead_id', $lead->id)->update(['external_id' => $event->external_id, 'metadata' => json_encode($enquiryMetadata)]);
            } else {
                DB::table('lead_enquiries')->insert(['lead_id' => $lead->id, 'source' => $source, 'campaign' => $payload['campaign'] ?? $payload['utm_campaign'] ?? '', 'external_id' => $event->external_id, 'metadata' => json_encode($enquiryMetadata), 'created_at' => now(), 'updated_at' => now()]);
            }
            $event->update(['status' => 'PROCESSED', 'lead_id' => $lead->id, 'attempts' => $this->attempts(), 'processed_at' => now(), 'error' => null]);
            $account->update(['status' => 'RECEIVING']);
        });
    }

    public function failed(?Throwable $exception): void
    {
        $error = $exception instanceof RuntimeException && $exception->getCode() === 93001
            ? $exception->getMessage()
            : 'Processing failed. Check account availability, capacity and worker logs.';
        IntegrationEvent::whereKey($this->eventId)->update(['status' => 'FAILED', 'attempts' => $this->tries, 'error' => $error]);
    }
}
