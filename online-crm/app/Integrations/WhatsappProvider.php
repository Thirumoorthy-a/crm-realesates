<?php

namespace App\Integrations;

use App\Models\IntegrationAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class WhatsappProvider
{
    public function authorize(Request $request, IntegrationAccount $account): bool
    {
        $secret = $account->credentials['app_secret'] ?? '';
        $signature = $request->header('X-Hub-Signature-256', '');

        return $secret !== '' && preg_match('/^sha256=[a-f0-9]{64}$/', $signature)
            && hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $signature);
    }

    public function messages(Request $request, IntegrationAccount $account): array
    {
        $data = $request->validate([
            'object' => ['required', 'in:whatsapp_business_account'],
            'entry' => ['required', 'array', 'max:100'],
            'entry.*.id' => ['required', 'string', 'max:100'],
            'entry.*.changes' => ['required', 'array', 'max:100'],
            'entry.*.changes.*.field' => ['required', 'string', 'max:100'],
            'entry.*.changes.*.value' => ['required', 'array'],
        ]);
        $messages = [];
        foreach ($data['entry'] as $entry) {
            if ($entry['id'] !== ($account->settings['waba_id'] ?? null)) {
                continue;
            }
            foreach ($entry['changes'] as $change) {
                $value = $change['value'];
                if ($change['field'] !== 'messages' || ($value['metadata']['phone_number_id'] ?? null) !== ($account->settings['phone_number_id'] ?? null)) {
                    continue;
                }
                Validator::make($value, [
                    'messages' => ['sometimes', 'array', 'max:100'],
                    'messages.*.id' => ['required', 'string', 'max:512'],
                    'messages.*.from' => ['required', 'string', 'regex:/^\d{7,15}$/'],
                    'messages.*.timestamp' => ['required', 'integer', 'min:0', 'max:4102444800'],
                    'messages.*.type' => ['required', 'string', 'max:40'],
                    'messages.*.referral' => ['sometimes', 'array'],
                    'contacts' => ['sometimes', 'array', 'max:100'],
                    'contacts.*.wa_id' => ['required', 'string', 'max:40'],
                    'contacts.*.profile.name' => ['sometimes', 'string', 'max:150'],
                ])->validate();
                foreach ($value['messages'] ?? [] as $message) {
                    // Only actual Meta ad referrals belong in this CRM connection.
                    if (($message['referral']['source_type'] ?? null) !== 'ad') {
                        continue;
                    }
                    // Delivery/read receipts and outgoing echoes are not lead enquiries.
                    $body = match ($message['type']) {
                        'text' => $message['text']['body'] ?? null,
                        'button' => $message['button']['text'] ?? null,
                        'interactive' => $message['interactive']['button_reply']['title'] ?? $message['interactive']['list_reply']['title'] ?? null,
                        'image', 'video', 'document' => $message[$message['type']]['caption'] ?? null,
                        default => null,
                    };
                    $referral = array_intersect_key($message['referral'] ?? [], array_flip(['source_type', 'source_id', 'source_url', 'headline', 'body', 'ctwa_clid']));
                    Validator::make(['body' => $body, 'referral' => $referral], ['body' => ['nullable', 'string', 'max:10000'], 'referral' => ['array'], 'referral.*' => ['nullable', 'string', 'max:2000']])->validate();
                    $name = collect($value['contacts'] ?? [])->firstWhere('wa_id', $message['from'])['profile']['name'] ?? $message['from'];
                    $messages[] = ['external_id' => $message['id'], 'phone' => $message['from'], 'name' => $name, 'type' => $message['type'], 'body' => $body, 'referral' => $referral, 'timestamp' => (int) $message['timestamp']];
                }
            }
        }

        return $messages;
    }
}
