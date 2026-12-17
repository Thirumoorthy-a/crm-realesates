<?php

namespace App\Http\Controllers;

use App\Integrations\WebsiteProvider;
use App\Jobs\ProcessIntegrationEvent;
use App\Jobs\ProcessWhatsappEvent;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class IntegrationController extends Controller
{
    public function receive(Request $request, IntegrationAccount $account, WebsiteProvider $provider)
    {
        abort_unless($account->is_active && $account->provider === 'website' && $provider->authorize($request, $account), 401);
        $payload = $provider->validate($request);
        $event = DB::transaction(function () use ($account, $payload) {
            IntegrationAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();

            return IntegrationEvent::firstOrCreate(['integration_account_id' => $account->id, 'external_id' => $payload['external_id']], ['payload' => $payload]);
        });
        if ($event->wasRecentlyCreated) {
            ProcessIntegrationEvent::dispatch($event->id);
        }

        return response()->json(['accepted' => true, 'event_id' => $event->id, 'status' => $event->status], 202);
    }

    public function index()
    {
        Gate::authorize('manage-company');
        IntegrationEvent::trimInbox();

        $accounts = IntegrationAccount::orderBy('name')->get();
        $mailboxes = [];
        $unreadableCredentials = [];
        foreach ($accounts as $account) {
            try {
                $credentials = $account->credentials;
                if ($account->provider === 'email') $mailboxes[$account->id] = $credentials['username'] ?? null;
            } catch (DecryptException $exception) {
                $unreadableCredentials[$account->id] = true;
            }
        }

        return view('company.integrations', ['accounts' => $accounts, 'mailboxes' => $mailboxes, 'unreadableCredentials' => $unreadableCredentials, 'executives' => User::whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])->where('is_active', true)->whereHas('team', fn ($query) => $query->where('is_active', true))->get(), 'events' => IntegrationEvent::inbox()->orderByDesc('id')->paginate(25)]);
    }

    public function retry(IntegrationEvent $event)
    {
        Gate::authorize('manage-company');
        DB::transaction(function () use ($event) {
            $event = IntegrationEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            abort_unless($event->status === 'FAILED', 422);
            $event->update(['status' => 'PENDING', 'error' => null]);
            if (IntegrationAccount::findOrFail($event->integration_account_id)->provider === 'whatsapp') {
                ProcessWhatsappEvent::dispatch($event->id);
            } else {
                ProcessIntegrationEvent::dispatch($event->id);
            }
        });

        return back()->with('notice', 'Event queued for retry.');
    }

    public function confirmClear()
    {
        Gate::authorize('manage-company');

        return view('company.clear-event-inbox');
    }

    public function clearInbox(Request $request)
    {
        Gate::authorize('manage-company');
        $request->validate(['confirmed' => ['accepted']]);
        DB::transaction(function () {
            $accounts = IntegrationAccount::orderBy('id')->lockForUpdate()->get();
            $through = (int) IntegrationEvent::max('id');
            foreach ($accounts as $account) {
                $account->update(['settings' => array_replace($account->settings ?? [], ['inbox_cleared_through_id' => $through])]);
            }
            IntegrationEvent::trimInbox();
        });

        return redirect()->route('integrations.index')->with('notice', 'Event inbox cleared. Leads and enquiry history were kept. New events will appear here.');
    }
}
