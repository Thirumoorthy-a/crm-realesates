<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('lead.create') && ($this->user()->role !== 'receptionist' || $this->input('source') === 'Walk-in');
    }

    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:150', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'max:40', 'required_without:name'],
            'email' => ['nullable', 'email', 'max:254'],
            'source' => ['required', Rule::in(config('crm.sources'))],
            'campaign' => ['nullable', 'string', 'max:200'],
            'inquiry' => ['nullable', 'string', 'max:5000'],
            'assignee_id' => [($this->user()->isAdmin() || $this->user()->role === 'receptionist') ? 'required' : 'nullable', 'integer', 'exists:users,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'visited_at' => ['nullable', 'date', 'before_or_equal:now'],
            'referrer_name' => ['required_if:source,Referral', 'nullable', 'string', 'max:150'],
            'referrer_phone' => ['nullable', 'string', 'max:40'],
            'referral_remarks' => ['nullable', 'string', 'max:3000'],
        ];
    }
}
