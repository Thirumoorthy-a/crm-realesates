<?php

namespace App\Http\Controllers;

use App\Integrations\WhatsappProvider;
use App\Jobs\ProcessWhatsappEvent;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WhatsappController extends Controller
{
    public function index(Request $request)
    {
        if (! $request->user()->can('manage-company')) {
            return redirect()->route('leads.index');
        }

        return view('whatsapp.index', [
            'capturedAds' => WhatsappMessage::orderByDesc('sent_at')->get(['integration_account_id', 'referral'])->filter(fn ($message) => ($message->referral['source_type'] ?? '') === 'ad' && preg_match('/^[0-9]+$/', $message->referral['source_id'] ?? ''))->unique(fn ($message) => $message->integration_account_id.':'.$message->referral['source_id'])->groupBy('integration_account_id'),
            'messages' => WhatsappMessage::whereNull('lead_id')->latest('sent_at')->paginate(30),
            'accounts' => $request->user()->can('manage-company') ? IntegrationAccount::where('provider', 'whatsapp')->get() : collect(),
            'executives' => $request->user()->can('manage-company') ? User::whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])->where('is_active', true)->whereHas('team', fn ($q) => $q->where('is_active', true))->get() : collect(),
        ]);
    }

    public function store(Request $request, AuditService $audit)
    {
        Gate::authorize('manage-company');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'waba_id' => ['required', 'regex:/^\d{1,100}$/'],
            'phone_number_id' => ['required', 'regex:/^\d{1,100}$/'],
            'app_secret' => ['required', 'string', 'min:16', 'max:255'],
            'verify_token' => ['nullable', 'string', 'min:16', 'max:150', 'regex:/^[A-Za-z0-9_-]+$/'],
            'assigned_user_id' => ['required', Rule::exists('users', 'id')->where('is_active', true)->whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])],
            'capture_organic' => ['sometimes', 'boolean'],
            'retention_days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);
        abort_unless(User::findOrFail($data['assigned_user_id'])->team?->is_active, 422, 'Select an executive in an active team.');
        $verify = $data['verify_token'] ?? Str::random(48);
        $account = DB::transaction(function () use ($data, $verify, $audit) {
            $account = IntegrationAccount::create([
                'provider' => 'whatsapp', 'name' => $data['name'], 'assigned_user_id' => $data['assigned_user_id'],
                'credentials' => ['app_secret' => $data['app_secret'], 'verify_token' => $verify],
                'settings' => ['waba_id' => $data['waba_id'], 'phone_number_id' => $data['phone_number_id'], 'capture_organic' => false, 'capture_since' => now()->toIso8601String(), 'retention_days' => (int) $data['retention_days']],
                'is_active' => true, 'status' => 'AWAITING_WEBHOOK',
            ]);
            $audit->record('whatsapp.configured', $account, ['name' => $account->name, 'phone_number_id' => $data['phone_number_id'], 'history_import' => false]);

            return $account;
        });

        return back()->with('notice', 'Configuration saved. No live connection has been verified.')->with('whatsapp_setup', ['url' => route('whatsapp.verify', $account), 'verify_token' => $verify]);
    }

    public function verify(Request $request, IntegrationAccount $account)
    {
        abort_unless($account->is_active && $account->provider === 'whatsapp', 404);
        // PHP normalizes dots in hub.* query parameters to underscores.
        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $token = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));
        $expected = $account->credentials['verify_token'] ?? '';
        abort_unless($mode === 'subscribe' && is_string($token) && $expected !== '' && hash_equals($expected, $token) && is_string($challenge) && strlen($challenge) <= 1000, 403);
        $account->update(['status' => 'WEBHOOK_VERIFIED']);

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request, IntegrationAccount $account, WhatsappProvider $provider)
    {
        abort_unless($account->is_active && $account->provider === 'whatsapp' && $provider->authorize($request, $account), 401);
        abort_if(strlen($request->getContent()) > 1024 * 1024, 413);
        $messages = $provider->messages($request, $account);
        $accepted = 0;
        foreach ($messages as $message) {
            // Explicit future-only capture: ignore old replays and never consume history sync fields.
            $since = Carbon::parse($account->settings['capture_since'] ?? $account->created_at)->timestamp;
            if ($message['timestamp'] < $since) {
                continue;
            }
            $event = DB::transaction(function () use ($account, $message) {
                IntegrationAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();

                return IntegrationEvent::firstOrCreate(['integration_account_id' => $account->id, 'external_id' => 'wa:'.hash('sha256', $message['external_id'])], ['payload' => $message]);
            });
            if ($event->wasRecentlyCreated) {
                ProcessWhatsappEvent::dispatch($event->id);
                $accepted++;
            }
        }

        return response()->json(['accepted' => $accepted]);
    }

    public function saveRouting(Request $request, IntegrationAccount $account, AuditService $audit)
    {
        if (! $request->filled('source_id') && $request->filled('captured_source_id')) {
            $request->merge(['source_id' => $request->input('captured_source_id')]);
        }
        Gate::authorize('manage-company');
        abort_unless($account->provider === 'whatsapp', 404);
        $data = $request->validate([
            'source_id' => ['required', 'regex:/^[0-9]{1,100}$/'],
            'label' => ['required', 'string', 'max:150'],
            'assigned_user_id' => ['required', Rule::exists('users', 'id')->where('is_active', true)->whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])],
        ]);
        $employee = User::findOrFail($data['assigned_user_id']);
        abort_unless($employee->is_available && $employee->team?->is_active, 422, 'Select an available employee in an active team.');
        DB::transaction(function () use ($account, $data, $audit) {
            $locked = IntegrationAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $settings = $locked->settings;
            $settings['ad_routing'][$data['source_id']] = ['label' => $data['label'], 'assigned_user_id' => (int) $data['assigned_user_id']];
            $locked->update(['settings' => $settings]);
            $audit->record('whatsapp.routing.saved', $locked, $data);
        });

        return back()->with('notice', 'Ad assignment saved. Applies to new leads; existing lead owners are preserved.');
    }

    public function assignEmployee(Request $request, IntegrationAccount $account, AuditService $audit)
    {
        Gate::authorize('manage-company');
        abort_unless($account->provider === 'whatsapp', 404);
        $data = $request->validate([
            'assigned_user_id' => ['required', Rule::exists('users', 'id')->where('is_active', true)->whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])],
        ]);
        $employee = User::findOrFail($data['assigned_user_id']);
        abort_unless($employee->is_available && $employee->team?->is_active, 422, 'Select an available employee in an active team.');
        DB::transaction(function () use ($account, $employee, $audit) {
            $locked = IntegrationAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $locked->update(['assigned_user_id' => $employee->id]);
            $audit->record('whatsapp.employee.assigned', $locked, ['assigned_user_id' => $employee->id]);
        });

        return back()->with('notice', 'Default employee saved. New unmatched ad leads go to this employee. Existing leads and per-ad rules stay unchanged.');
    }

    public function deleteRouting(IntegrationAccount $account, string $sourceId, AuditService $audit)
    {
        Gate::authorize('manage-company');
        abort_unless($account->provider === 'whatsapp', 404);
        DB::transaction(function () use ($account, $sourceId, $audit) {
            $locked = IntegrationAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $settings = $locked->settings;
            unset($settings['ad_routing'][$sourceId]);
            $locked->update(['settings' => $settings]);
            $audit->record('whatsapp.routing.removed', $locked, ['source_id' => $sourceId]);
        });

        return back()->with('notice', 'Assignment removed. Future unmatched enquiries use the default employee.');
    }

    public function convert(WhatsappMessage $message, \App\Services\WhatsappIngestionService $service)
    {
        Gate::authorize('manage-company');
        $event = IntegrationEvent::where('integration_account_id', $message->integration_account_id)
            ->where('external_id', 'wa:'.hash('sha256', $message->external_id))->firstOrFail();
        abort_if($event->status === 'PURGED', 422, 'The original event is no longer available.');
        $service->process($event->id, 1, true);

        return back()->with('notice', $message->fresh()->lead_id ? 'Enquiry linked to a lead. New leads notify the assigned employee.' : 'This message is not a qualifying enquiry.');
    }

    public function toggle(IntegrationAccount $account, AuditService $audit)
    {
        Gate::authorize('manage-company');
        abort_unless($account->provider === 'whatsapp', 404);
        DB::transaction(function () use ($account, $audit) {
            $account->update(['is_active' => ! $account->is_active]);
            $audit->record('whatsapp.toggled', $account, ['is_active' => $account->is_active]);
        });

        return back()->with('notice', 'WhatsApp capture '.($account->is_active ? 'enabled.' : 'paused.'));
    }
}
