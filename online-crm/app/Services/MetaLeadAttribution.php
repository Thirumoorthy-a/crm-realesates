<?php
namespace App\Services;

use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class MetaLeadAttribution
{
    public function enrich(IntegrationEvent $event): void
    {
        $account = IntegrationAccount::findOrFail($event->integration_account_id);
        if ($account->provider !== 'meta' || ! $account->is_active) return;
        $payload = $event->payload;
        $metadata = $payload['metadata'] ?? [];
        $pageId = (string) ($account->settings['page_id'] ?? '');
        $formId = (string) ($payload['form_id'] ?? '');
        foreach (['page' => $pageId, 'form' => $formId] as $kind => $id) {
            if (!preg_match('/^\d+$/', $id)) continue;
            $metadata['meta_'.$kind.'_id'] = $id;
            if (!empty($metadata['meta_'.$kind.'_name'])) continue;
            try {
                $response = Http::timeout(8)->withToken($account->credentials['page_access_token'] ?? '')
                    ->get('https://graph.facebook.com/v21.0/'.$id, ['fields' => 'name']);
                $name = $response->json('name');
                if ($response->successful() && is_string($name) && $name !== '') {
                    $metadata['meta_'.$kind.'_name'] = mb_substr($name, 0, 255);
                }
            } catch (Throwable) {
                // Optional names must not prevent lead capture. Keep IDs as fallbacks.
            }
        }
        $event->update(['payload' => array_replace($payload, ['metadata' => $metadata])]);
        if ($event->lead_id) {
            foreach (DB::table('lead_enquiries')->where('lead_id', $event->lead_id)->where('external_id', $event->external_id)->get() as $enquiry) {
                $existing = json_decode($enquiry->metadata ?? '{}', true) ?: [];
                DB::table('lead_enquiries')->where('id', $enquiry->id)->update(['metadata' => json_encode(array_replace($existing, $metadata))]);
            }
        }
    }
}
