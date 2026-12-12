<?php

namespace App\Integrations;

use App\Models\IntegrationAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class GoogleAdsProvider implements LeadProvider
{
    public function authorize(Request $request, IntegrationAccount $account): bool
    {
        $expected = $account->credentials['google_key'] ?? '';
        $supplied = $request->input('google_key');

        return is_string($supplied) && $expected !== '' && hash_equals($expected, $supplied);
    }

    public function validate(Request $request): array
    {
        $data = $request->validate([
            'lead_id' => ['required', 'string', 'max:150'],
            'user_column_data' => ['required', 'array', 'max:100'],
            'user_column_data.*.column_id' => ['required', 'string', 'max:100'],
            'user_column_data.*.string_value' => ['required', 'string', 'max:5000'],
            'form_id' => ['nullable', 'integer', 'min:0'], 'campaign_id' => ['nullable', 'integer', 'min:0'],
            'adgroup_id' => ['nullable', 'integer', 'min:0'], 'creative_id' => ['nullable', 'integer', 'min:0'],
            'gcl_id' => ['nullable', 'string', 'max:500'], 'is_test' => ['nullable', 'boolean'],
            'lead_submit_time' => ['nullable', 'date'], 'lead_source' => ['nullable', 'in:LEAD_FORM'],
        ]);
        $fields = collect($data['user_column_data'])->pluck('string_value', 'column_id');
        $name = $fields->get('FULL_NAME') ?: trim($fields->get('FIRST_NAME', '').' '.$fields->get('LAST_NAME', ''));
        $payload = ['external_id' => $data['lead_id'], 'name' => $name ?: ($fields->get('PHONE_NUMBER') ?: ''), 'phone' => $fields->get('PHONE_NUMBER'), 'email' => $fields->get('EMAIL'), 'campaign' => '', 'inquiry' => '', 'is_test' => (bool) ($data['is_test'] ?? false), 'metadata' => collect($data)->except('user_column_data')->all()];
        Validator::make($payload, ['name' => ['required', 'string', 'max:150'], 'phone' => ['required', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:254']])->validate();

        return $payload;
    }
}
