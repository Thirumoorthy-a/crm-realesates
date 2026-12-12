<?php

namespace App\Integrations;

use App\Models\IntegrationAccount;
use Illuminate\Http\Request;

interface LeadProvider
{
    public function authorize(Request $request, IntegrationAccount $account): bool;

    public function validate(Request $request): array;
}
