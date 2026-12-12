<?php

namespace App\Http\Controllers;

use App\Integrations\GoogleAdsProvider;
use App\Jobs\ProcessIntegrationEvent;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class GoogleAdsController extends Controller
{
    public function store(Request $request)
    {
        Gate::authorize('manage-company');
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'google_key' => ['required', 'string', 'min:16', 'max:255'], 'assigned_user_id' => ['required', Rule::exists('users', 'id')->where('is_active', true)->whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])]]);
        abort_unless(User::findOrFail($data['assigned_user_id'])->team?->is_active, 422);
        $account = IntegrationAccount::create(['provider' => 'google_ads', 'name' => $data['name'], 'assigned_user_id' => $data['assigned_user_id'], 'credentials' => ['google_key' => $data['google_key']], 'is_active' => true, 'status' => 'AWAITING_WEBHOOK']);

        return back()->with('notice', 'Google lead-form endpoint configured; not live-verified. Callback: '.url('/webhooks/google-ads/'.$account->id));
    }

    public function receive(Request $request, IntegrationAccount $account, GoogleAdsProvider $provider)
    {
        abort_unless($account->is_active && $account->provider === 'google_ads' && $provider->authorize($request, $account), 401);
        abort_if(strlen($request->getContent()) > 1024 * 1024, 413);
        $payload = $provider->validate($request);
        $event = DB::transaction(function () use ($account, $payload) {
            IntegrationAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();

            return IntegrationEvent::firstOrCreate(['integration_account_id' => $account->id, 'external_id' => $payload['external_id']], ['payload' => $payload]);
        });
        if ($event->wasRecentlyCreated) {
            ProcessIntegrationEvent::dispatch($event->id);
        }

        return response()->json((object) []);
    }
}
