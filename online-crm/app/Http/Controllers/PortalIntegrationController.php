<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessIntegrationEvent;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\User;
use App\Services\AuditService;
use App\Services\MobileNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PortalIntegrationController extends Controller
{
    private const FIELDS = ['external_id', 'name', 'phone', 'email', 'campaign', 'inquiry'];

    private function settings(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'portal' => ['required', Rule::in(array_keys(config('portals')))],
            'assigned_user_id' => ['required', Rule::exists('users', 'id')->where('is_active', true)->whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])],
            'campaign' => ['nullable', 'string', 'max:200'],
            'field_map' => ['nullable', 'array:external_id,name,phone,email,campaign,inquiry'],
            'field_map.*' => ['nullable', 'string', 'max:100', 'regex:/^[a-zA-Z0-9_.]+$/D'],
        ]);
        $user = User::findOrFail($data['assigned_user_id']);
        abort_unless($user->is_available && $user->team?->is_active, 422, 'Choose an available employee in an active team.');
        $map = [];
        foreach (self::FIELDS as $field) { $map[$field] = $data['field_map'][$field] ?? $field; }

        return ['name' => $data['name'], 'assigned_user_id' => (int) $data['assigned_user_id'], 'settings' => ['portal' => $data['portal'], 'campaign' => $data['campaign'] ?? '', 'field_map' => $map]];
    }

    public function store(Request $request, AuditService $audit)
    {
        Gate::authorize('manage-company');
        $data = $this->settings($request);
        $token = Str::random(64);
        $account = DB::transaction(function () use ($data, $token, $audit) {
            $account = IntegrationAccount::create($data + ['provider' => 'portal', 'is_active' => true, 'status' => 'AWAITING_PROVIDER', 'credentials' => ['token_hash' => hash('sha256', $token)]]);
            $audit->record('portal.configured', $account, ['portal' => $data['settings']['portal']]);

            return $account;
        });

        return redirect(route('integrations.index').'#portal-connections')->with('notice', 'Portal endpoint created. Ask the portal team to enable delivery and confirm its payload format.')->with('portal_setup', ['url' => route('portal.receive', $account), 'token' => $token]);
    }

    public function update(Request $request, IntegrationAccount $account, AuditService $audit)
    {
        Gate::authorize('manage-company');
        abort_unless($account->provider === 'portal', 404);
        $data = $this->settings($request);
        abort_unless($data['settings']['portal'] === ($account->settings['portal'] ?? null), 422, 'Create a new connection to change the portal.');
        DB::transaction(function () use ($account, $data, $audit) {
            $locked = IntegrationAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $locked->update(['name' => $data['name'], 'assigned_user_id' => $data['assigned_user_id'], 'settings' => array_replace($locked->settings ?? [], $data['settings'])]);
            $audit->record('portal.updated', $locked, ['assigned_user_id' => $data['assigned_user_id']]);
        });

        return back()->with('notice', 'Portal assignment and field mapping updated.');
    }

    public function rotate(Request $request, IntegrationAccount $account, AuditService $audit)
    {
        Gate::authorize('manage-company');
        abort_unless($account->provider === 'portal', 404);
        $request->validate(['confirmed' => ['accepted']]);
        $token = Str::random(64);
        DB::transaction(function () use ($account, $token, $audit) {
            $account->update(['credentials' => ['token_hash' => hash('sha256', $token)]]);
            $audit->record('portal.token_rotated', $account);
        });

        return back()->with('portal_setup', ['url' => route('portal.receive', $account), 'token' => $token])->with('notice', 'New token generated. Update the portal team; the previous token no longer works.');
    }

    public function toggle(IntegrationAccount $account, AuditService $audit)
    {
        Gate::authorize('manage-company');
        abort_unless($account->provider === 'portal', 404);
        DB::transaction(function () use ($account, $audit) {
            $locked = IntegrationAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $locked->update(['is_active' => ! $locked->is_active]);
            $audit->record('portal.capture_toggled', $locked, ['is_active' => $locked->is_active]);
        });

        return back()->with('notice', 'Portal capture setting updated. Credentials and leads kept.');
    }

    public function receive(Request $request, IntegrationAccount $account)
    {
        abort_unless($account->provider === 'portal' && $account->is_active, 404);
        $expected = $account->credentials['token_hash'] ?? '';
        abort_unless($expected && $request->bearerToken() && hash_equals($expected, hash('sha256', $request->bearerToken())), 401);
        abort_if(strlen($request->getContent()) > 256 * 1024, 413);
        $source = $account->settings['portal'] ?? '';
        abort_unless(array_key_exists($source, config('portals')), 422);
        $payload = [];
        foreach (self::FIELDS as $field) {
            $value = data_get($request->all(), $account->settings['field_map'][$field] ?? $field);
            $payload[$field] = is_scalar($value) ? (string) $value : $value;
        }
        $payload['campaign'] = $payload['campaign'] ?: ($account->settings['campaign'] ?? '');
        $payload = Validator::make($payload, [
            'external_id' => ['required', 'string', 'max:150'], 'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[+0-9() .-]{7,40}$/'],
            'email' => ['nullable', 'email', 'max:254'], 'campaign' => ['nullable', 'string', 'max:200'], 'inquiry' => ['nullable', 'string', 'max:5000'],
        ])->validate();
        abort_unless(MobileNumber::normalize($payload['phone']), 422, 'A valid buyer mobile number is required.');
        $payload['source'] = $source;
        $payload['metadata'] = ['portal' => $source, 'capture_method' => 'Authenticated portal webhook'];
        $event = DB::transaction(function () use ($account, $payload) {
            IntegrationAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $event = IntegrationEvent::firstOrCreate(['integration_account_id' => $account->id, 'external_id' => $payload['external_id']], ['payload' => $payload]);
            if ($event->wasRecentlyCreated) { ProcessIntegrationEvent::dispatch($event->id); }

            return $event;
        });

        return response()->json(['accepted' => $event->wasRecentlyCreated, 'event_id' => $event->id], 202);
    }
}
