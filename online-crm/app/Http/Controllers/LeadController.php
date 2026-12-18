<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLeadRequest;
use App\Models\Lead;
use App\Models\FollowupTask;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Services\AuditService;
use App\Services\LeadIntakeService;
use App\Services\MobileNumber;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LeadController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'source' => ['nullable', 'string', 'in:'.implode(',', config('crm.sources'))],
            'status' => ['nullable', 'string', 'in:'.implode(',', config('crm.statuses'))],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'project_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])],
            'unassigned' => ['nullable', 'boolean'],
        ]);

        $query = Lead::query()
            ->visibleTo($user)
            ->with(['team:id,name', 'assignee:id,name', 'project:id,name', 'latestMetaEnquiry', 'latestEnquiry', 'latestAssignment'])
            ->withCount('enquiries')
            ->with(['customer' => fn ($query) => $query->select('id')->withCount([
                'leads' => fn ($leads) => $leads->visibleTo($user),
            ])])
            ->latest('id');
        if (! empty($filters['q'])) {
            $search = '%'.$filters['q'].'%';
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', $search)
                    ->orWhere('phone', 'like', $search)
                    ->orWhere('email', 'like', $search)
                    ->orWhere('campaign', 'like', $search);
            });
        }
        foreach (['source', 'status'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if ($user->isAdmin()) {
            foreach (['team_id', 'assignee_id'] as $field) {
                if (! empty($filters[$field])) {
                    $query->where($field === 'assignee_id' ? 'assigned_user_id' : $field, $filters[$field]);
                }
            }
        }

        if (! empty($filters['project_id'])) {
            $query->where('project_id', $filters['project_id']);
        }
        if (! empty($filters['from'])) $query->whereDate('created_at', '>=', $filters['from']);
        if (! empty($filters['to'])) $query->whereDate('created_at', '<=', $filters['to']);

        if ($request->boolean('unassigned')) {
            abort_unless($user->isAdmin() && $user->hasPermission('lead.assign'), 403);
            $query->whereNull('assigned_user_id');
        }
        $leads = $query->paginate($filters['per_page'] ?? 25)->withQueryString();
        $counts = Lead::visibleTo($user)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(status = 'New') as new_count")
            ->selectRaw("SUM(status = 'Won') as converted_count")
            ->first();

        return view('leads.index', [
            'leads' => $leads,
            'filters' => $filters,
            'sources' => config('crm.sources'),
            'statuses' => config('crm.statuses'),
            'counts' => $counts,
            'assignmentSummary' => $user->isAdmin() && $user->hasPermission('lead.assign') ? app(\App\Services\LeadAssignmentInbox::class)->summary($user) : null,
            'pendingFollowups' => FollowupTask::visibleTo($user)->where('status', 'PENDING')->count(),
            'projects' => Project::visibleTo($user)->where('is_active', true)->get(),
            'teams' => $user->isAdmin() ? Team::where('is_active', true)->orderBy('name')->get() : collect(),
            'members' => ($user->isAdmin() || $user->role === 'receptionist')
                ? User::assignableTo($user)->with('team')->whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])->where('is_active', true)->orderBy('name')->get()
                : collect(),
        ]);
    }

    public function store(StoreLeadRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $assignee = $user;
        if ($user->isAdmin() || $user->role === 'receptionist') {
            $assignee = User::assignableTo($user)
                ->whereKey($validated['assignee_id'])
                ->whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])
                ->where('is_active', true)
                ->whereHas('team', fn ($query) => $query->where('is_active', true))
                ->first();
            if (! $assignee) {
                return back()->withInput()->withErrors(['assignee_id' => 'Choose an active team member.']);
            }
        }
        if (! empty($validated['project_id'])) {
            Project::visibleTo($user)->where('is_active', true)->findOrFail($validated['project_id']);
        }

        $normalizedPhone = $this->normalizePhone($validated['phone'] ?? '');
        if ($normalizedPhone && ($existing = Lead::whereIn('phone_normalized', MobileNumber::variants($normalizedPhone))->first())) {
            if ($validated['source'] === 'Walk-in' && User::assignableTo($user)->whereKey($existing->assigned_user_id)->exists()) {
                DB::table('visitors')->insert(['lead_id' => $existing->id, 'created_by' => $user->id, 'visited_at' => $validated['visited_at'] ?? now(), 'remarks' => $validated['inquiry'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            }

            return back()->withInput()->with('notice', 'That phone number already exists; the existing lead was kept.');
        }

        try {
            DB::transaction(function () use ($validated, $normalizedPhone, $assignee, $user) {
                $lead = app(LeadIntakeService::class)->create([
                    'name' => $validated['name'] ?? '',
                    'phone' => $validated['phone'] ?? '',
                    'email' => $validated['email'] ?? '',
                    'source' => $validated['source'],
                    'campaign' => $validated['campaign'] ?? '',
                    'inquiry' => $validated['inquiry'] ?? '',
                    'phone_normalized' => $normalizedPhone,
                    'status' => 'New',
                    'team_id' => $assignee->team_id,
                    'assigned_user_id' => $assignee->id,
                    'created_by' => $user->id,
                    'project_id' => $validated['project_id'] ?? null,
                ], $assignee, $user);
                if ($validated['source'] === 'Walk-in') {
                    DB::table('visitors')->insert(['lead_id' => $lead->id, 'created_by' => $user->id, 'visited_at' => $validated['visited_at'] ?? now(), 'remarks' => $validated['inquiry'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
                }
                if ($validated['source'] === 'Referral') {
                    DB::table('referrals')->insert(['lead_id' => $lead->id, 'name' => $validated['referrer_name'], 'phone' => $validated['referrer_phone'] ?? null, 'remarks' => $validated['referral_remarks'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
                }
            });
        } catch (QueryException $exception) {
            if ($normalizedPhone && $this->isUniqueViolation($exception)
                && Lead::whereIn('phone_normalized', MobileNumber::variants($normalizedPhone))->exists()) {
                return back()->withInput()->with('notice', 'That phone number already exists; the existing lead was kept.');
            }

            throw $exception;
        }

        return redirect()->route('leads.index')->with('notice', 'Lead saved and assigned.');
    }

    public function updateStatus(Request $request, Lead $lead): RedirectResponse
    {
        Gate::authorize('update', $lead);
        $validated = $request->validate([
            'status' => ['required', Rule::in(config('crm.statuses'))],
        ]);
        DB::transaction(function () use ($lead, $validated) {
            $before = $lead->status;
            $stage = match ($validated['status']) {
                'New' => 'NEW', 'Contacted' => 'CONTACTED', 'Qualified' => 'INTERESTED', 'Won' => 'CLOSED_WON', 'Lost' => 'CLOSED_LOST'
            };
            if ($stage === 'CLOSED_LOST' && ! $lead->lost_reason) {
                throw ValidationException::withMessages(['status' => 'Open lead details and record a lost reason first.']);
            }
            $lead->update(['status' => $validated['status'], 'stage' => $stage]);
            app(AuditService::class)->record('lead.status', $lead, ['before' => $before, 'after' => $validated['status']]);
        });

        return back()->with('notice', 'Lead status updated.');
    }

    private function normalizePhone(string $phone): ?string
    {
        return MobileNumber::normalize($phone);
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return str_contains(strtolower($exception->getMessage()), 'unique')
            || str_contains(strtolower($exception->getMessage()), 'duplicate');
    }
}
