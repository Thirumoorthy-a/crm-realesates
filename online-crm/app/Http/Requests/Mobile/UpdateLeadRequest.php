<?php

namespace App\Http\Requests\Mobile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:150'], 'email' => ['nullable', 'email', 'max:254'], 'project_id' => ['nullable', 'integer'], 'temperature' => ['required', Rule::in(['HOT', 'WARM', 'COLD'])], 'budget_min' => ['nullable', 'numeric', 'min:0'], 'budget_max' => ['nullable', 'numeric', 'gte:budget_min'], 'plot_size' => ['nullable', 'string', 'max:100'], 'preferred_location' => ['nullable', 'string', 'max:150'], 'inquiry' => ['nullable', 'string', 'max:5000'], 'expected_updated_at' => ['required', 'date'], 'expected_version' => ['nullable', 'integer', 'min:1']];
    }
}
