<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImportLeadsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('lead.import') ?? false;
    }

    public function rules(): array
    {
        return [
            'upload' => ['required', 'file', 'max:'.(int) (config('crm.max_import_bytes') / 1024)],
            'default_source' => ['required', Rule::in(config('crm.sources'))],
            'assignee_id' => [$this->user()->isAdmin() ? 'required' : 'nullable', 'integer', 'exists:users,id'],
        ];
    }
}
