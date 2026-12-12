<?php

namespace App\Http\Controllers;

use App\Models\IntegrationAccount;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmailLeadController extends Controller
{
    public function store(Request $request)
    {
        Gate::authorize('manage-company');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'host' => ['required', 'string', 'max:190', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'username' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:255'],
            'assigned_user_id' => ['required', Rule::exists('users', 'id')->where('is_active', true)->whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])],
        ]);
        if (! User::findOrFail($data['assigned_user_id'])->team?->is_active) {
            throw ValidationException::withMessages([
                'assigned_user_id' => 'Choose an executive who belongs to an active team. Update their team in Staff management first.',
            ]);
        }
        IntegrationAccount::create([
            'provider' => 'email',
            'name' => $data['name'],
            'assigned_user_id' => $data['assigned_user_id'],
            'credentials' => ['host' => $data['host'], 'port' => (int) $data['port'], 'username' => $data['username'], 'password' => $data['password']],
            'settings' => ['mailbox' => 'INBOX'],
            'is_active' => true,
            'status' => 'AWAITING_MAIL',
        ]);

        return back()->with('notice', 'Lead mailbox added. Run "php artisan crm:fetch-lead-emails" or wait for the scheduler.');
    }
}
