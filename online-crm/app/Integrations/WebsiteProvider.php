<?php

namespace App\Integrations;

use App\Models\IntegrationAccount;
use Illuminate\Http\Request;

class WebsiteProvider implements LeadProvider
{
    public function authorize(Request $request, IntegrationAccount $account): bool
    {
        $expected = $account->credentials['token_hash'] ?? '';
        $token = $request->bearerToken() ?? '';
        $origins = $account->settings['allowed_origins'] ?? [];
        if ($origins && ! in_array($request->header('Origin'), $origins, true)) {
            return false;
        }

        return $expected !== '' && $token !== '' && hash_equals($expected, hash('sha256', $token));
    }

    public function validate(Request $request): array
    {
        return $request->validate([
            'external_id' => ['required', 'string', 'max:150'],
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[+0-9() .-]{7,40}$/'],
            'email' => ['nullable', 'email', 'max:254'],
            'campaign' => ['nullable', 'string', 'max:200'],
            'inquiry' => ['nullable', 'string', 'max:5000'],
            'utm_source' => ['nullable', 'string', 'max:200'],
            'utm_medium' => ['nullable', 'string', 'max:200'],
            'utm_campaign' => ['nullable', 'string', 'max:200'],
            'utm_term' => ['nullable', 'string', 'max:200'],
            'utm_content' => ['nullable', 'string', 'max:200'],
            'gclid' => ['nullable', 'string', 'max:250'],
            'website' => ['nullable', 'size:0'],
        ]);
    }
}
