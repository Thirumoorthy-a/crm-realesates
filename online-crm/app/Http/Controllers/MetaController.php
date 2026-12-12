<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessIntegrationEvent;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class MetaController extends Controller
{
    public function updateToken(Request $request, IntegrationAccount $account)
    {
        Gate::authorize('manage-company');
        abort_unless($account->provider === 'meta', 404);
        $data = $request->validate(['page_access_token' => ['required', 'string', 'min:20', 'max:2000']]);
        try {
            $response = Http::timeout(15)->withToken($data['page_access_token'])
                ->get('https://graph.facebook.com/v21.0/me', ['fields' => 'id,name']);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw ValidationException::withMessages(['page_access_token' => 'Could not contact Meta to validate this token. Try again later.']);
        }
        if (! $response->successful()) {
            throw ValidationException::withMessages(['page_access_token' => 'Meta rejected this token. Generate a new Page access token.']);
        }
        if ((string) $response->json('id') !== (string) ($account->settings['page_id'] ?? '')) {
            throw ValidationException::withMessages(['page_access_token' => 'This token belongs to a different Page or user. Select the correct Page in Graph API Explorer.']);
        }
        DB::transaction(function () use ($account, $data) {
            $locked = IntegrationAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $locked->update(['credentials' => array_replace($locked->credentials ?? [], ['page_access_token' => $data['page_access_token']])]);
        });

        return redirect()->route('integrations.index')->with('notice', 'Page token updated for '.$account->name.'. Retry one failed event to check lead retrieval permissions.');
    }

    public function store(Request $request)
    {
        Gate::authorize('manage-company');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'page_id' => ['required', 'regex:/^\d{5,30}$/'],
            'app_secret' => ['required', 'string', 'min:16', 'max:255'],
            'verify_token' => ['required', 'string', 'min:16', 'max:255'],
            'page_access_token' => ['required', 'string', 'min:20', 'max:2000'],
            'assigned_user_id' => ['required', Rule::exists('users', 'id')->where('is_active', true)->whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])],
        ]);
        abort_unless(User::findOrFail($data['assigned_user_id'])->team?->is_active, 422);
        $account = IntegrationAccount::create([
            'provider' => 'meta',
            'name' => $data['name'],
            'assigned_user_id' => $data['assigned_user_id'],
            'credentials' => $request->only(['app_secret', 'verify_token', 'page_access_token']),
            'settings' => ['page_id' => $data['page_id']],
            'is_active' => true,
            'status' => 'AWAITING_WEBHOOK',
        ]);

        return back()->with('notice', 'Meta endpoint configured. Callback URL: '.url('/webhooks/meta/'.$account->id));
    }

    public function verify(Request $request, IntegrationAccount $account)
    {
        $expected = $account->credentials['verify_token'] ?? '';
        $supplied = $request->query('hub_verify_token');
        abort_unless($account->is_active && $account->provider === 'meta' && $request->query('hub_mode') === 'subscribe' && is_string($supplied) && $expected !== '' && hash_equals($expected, $supplied), 403);

        return response((string) preg_replace('/\D/', '', (string) $request->query('hub_challenge')), 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request, IntegrationAccount $account)
    {
        abort_unless($account->is_active && $account->provider === 'meta', 404);
        abort_if(strlen($request->getContent()) > 1024 * 1024, 413);
        $secret = $account->credentials['app_secret'] ?? '';
        $signature = (string) $request->header('X-Hub-Signature-256');
        abort_unless($secret !== '' && hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $signature), 401);

        // One Meta app has one Page callback. Route all its Pages by Page ID,
        // but only to connections sharing the already verified app secret.
        $accounts = IntegrationAccount::where('provider', 'meta')->where('is_active', true)->orderBy('id')->get()
            ->filter(fn ($candidate) => is_string($candidate->credentials['app_secret'] ?? null)
                && hash_equals($secret, $candidate->credentials['app_secret']));
        foreach ((array) $request->json('entry', []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = $change['value'] ?? [];
                $leadId = (string) ($value['leadgen_id'] ?? '');
                $pageId = (string) ($value['page_id'] ?? $entry['id'] ?? '');
                if (($change['field'] ?? '') !== 'leadgen' || ! preg_match('/^\d{5,40}$/', $leadId)
                    || (isset($entry['id']) && (string) $entry['id'] !== $pageId)) {
                    continue;
                }
                $target = $accounts->first(fn ($candidate) => (string) ($candidate->settings['page_id'] ?? '') === $pageId);
                if (! $target) {
                    continue;
                }
                $event = DB::transaction(function () use ($target, $leadId, $value) {
                    IntegrationAccount::whereKey($target->id)->lockForUpdate()->firstOrFail();

                    return IntegrationEvent::firstOrCreate(
                        ['integration_account_id' => $target->id, 'external_id' => $leadId],
                        ['payload' => ['external_id' => $leadId, 'form_id' => $value['form_id'] ?? null, 'ad_id' => $value['ad_id'] ?? null]]
                    );
                });
                if ($event->wasRecentlyCreated) {
                    ProcessIntegrationEvent::dispatch($event->id);
                }
            }
        }

        return response()->json(['received' => true]);
    }
}
