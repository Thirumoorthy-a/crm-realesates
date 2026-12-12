<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-company');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'alpha_dash', 'max:30', Rule::unique('projects')->ignore($this->route('project'))],
            'type' => ['required', Rule::in(['Plots', 'Apartments', 'Villas', 'Commercial', 'Other'])],
            'location' => ['nullable', 'string', 'max:200'],
            'city' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:3000'],
            'maps_url' => ['nullable', 'url:http,https', 'max:1000'],
            'price_per_sqft' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'approval_reference' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'amenities' => ['nullable', 'string', 'max:5000'],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('is_active', true)],
            'team_ids' => ['nullable', 'array'],
            'team_ids.*' => ['integer', 'distinct', Rule::exists('teams', 'id')->where('is_active', true)],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
