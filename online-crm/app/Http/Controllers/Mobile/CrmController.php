<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Resources\MobileLeadResource;
use App\Models\Booking;
use App\Models\FollowupTask;
use App\Models\Lead;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Models\User;
use App\Notifications\CrmNotification;
use App\Services\AuditService;
use App\Services\FollowupService;
use App\Services\LeadIntakeService;
use App\Services\MobileNumber;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CrmController extends Controller
{
    public function dashboard(Request $request)
    {
        $user = $request->user();
        $leads = Lead::visibleTo($user);
        $bookings = Booking::whereHas('lead', fn ($q) => $q->visibleTo($user))->whereDate('booking_date', today())->where('status', 'CONFIRMED');
        $extra = ['pending_leads' => (clone $leads)->whereNotIn('status', ['Won', 'Lost'])->count(), 'hot_leads' => (clone $leads)->where('temperature', 'HOT')->count(), 'completed_visits' => SiteVisit::visibleTo($user)->where('status', 'COMPLETED')->count(), 'scheduled_visits' => SiteVisit::visibleTo($user)->where('status', 'SCHEDULED')->count(), 'won' => (clone $leads)->where('status', 'Won')->count(), 'lost' => (clone $leads)->where('status', 'Lost')->count(), 'recent_leads' => (clone $leads)->latest('id')->limit(5)->get(['id', 'name', 'source', 'status', 'created_at']), 'upcoming_tasks' => FollowupTask::visibleTo($user)->with('lead:id,name')->where('status', 'PENDING')->where('due_at', '>=', now())->orderBy('due_at')->limit(5)->get(['id', 'lead_id', 'due_at', 'type'])];
        $total = (clone $leads)->count();
        $extra['conversion_rate'] = $total ? round($extra['won'] / $total * 100, 1) : 0;

        return $extra + ['today' => today()->toDateString(), 'timezone' => config('app.timezone'), 'total_leads' => (clone $leads)->count(), 'today_leads' => (clone $leads)->whereDate('created_at', today())->count(), 'today_followups' => FollowupTask::visibleTo($user)->where('status', 'PENDING')->whereDate('due_at', today())->count(), 'today_visits' => SiteVisit::visibleTo($user)->where('status', 'SCHEDULED')->whereDate('scheduled_at', today())->count(), 'today_sales' => (clone $bookings)->count(), 'today_sales_value' => (string) (clone $bookings)->sum('total_sale_value'), 'overdue' => FollowupTask::visibleTo($user)->where('status', 'PENDING')->where('due_at', '<', now())->count()];
    }

    public function leads(Request $request)
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:150'], 'status' => ['nullable', Rule::in(config('crm.statuses'))], 'today' => ['nullable', 'boolean'], 'pending' => ['nullable', 'boolean'], 'unassigned' => ['nullable', 'boolean'], 'source' => ['nullable', Rule::in(config('crm.sources'))], 'temperature' => ['nullable', Rule::in(['HOT', 'WARM', 'COLD'])], 'project_id' => ['nullable', 'integer'], 'customer_id' => ['nullable', 'integer'], 'stage' => ['nullable', Rule::in(config('crm.stages'))], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $query = Lead::visibleTo($request->user())->with(['team:id,name', 'assignee:id,name', 'project:id,name', 'latestMetaEnquiry', 'latestEnquiry', 'latestAssignment'])->withCount('enquiries')->addSelect(['next_followup' => FollowupTask::select('due_at')->whereColumn('lead_id', 'leads.id')->where('status', 'PENDING')->orderBy('due_at')->limit(1), 'last_contacted_at' => DB::table('lead_activities')->select('created_at')->whereColumn('lead_id', 'leads.id')->latest('created_at')->limit(1)]);
        foreach (['source', 'temperature', 'project_id', 'customer_id', 'stage'] as $field) {
            if (! empty($data[$field])) {
                $query->where($field, $data[$field]);
            }
        }
        if (! empty($data['from'])) {
            $query->whereDate('leads.created_at', '>=', $data['from']);
        }
        if (! empty($data['to'])) {
            $query->whereDate('leads.created_at', '<=', $data['to']);
        }
        if ($request->boolean('unassigned')) {
            abort_unless($request->user()->hasPermission('lead.assign'), 403);
            $query->whereNull('assigned_user_id');
        }
        if ($request->boolean('pending')) {
            $query->whereNotIn('status', ['Won', 'Lost']);
        }
        if (! empty($data['q'])) {
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$data['q'].'%')->orWhere('phone', 'like', '%'.$data['q'].'%')->orWhere('email', 'like', '%'.$data['q'].'%'));
        }
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        if ($request->boolean('today')) {
            $query->whereDate('created_at', today());
        }

        return $query->latest('id')->paginate(25)->through(fn ($lead) => $this->leadData($lead));
    }

    private function leadData(Lead $lead): array
    {
        return (new MobileLeadResource($lead))->resolve();
    }

    public function lead(Request $request, int $id)
    {
        $lead = Lead::visibleTo($request->user())->with(['team', 'assignee', 'latestMetaEnquiry'])->withCount('enquiries')->findOrFail($id);
        $data = $this->leadData($lead);
        $data['can_update'] = Gate::allows('update', $lead);
        $data['can_assign'] = $request->user()->hasPermission('lead.assign');
        $data['next_followup'] = FollowupTask::where('lead_id', $id)->where('status', 'PENDING')->min('due_at');
        $data['last_contacted_at'] = DB::table('lead_activities')->where('lead_id', $id)->max('created_at');
        $data['activities'] = DB::table('lead_activities')->leftJoin('users', 'users.id', '=', 'lead_activities.user_id')
            ->where('lead_activities.lead_id', $id)->orderByDesc('lead_activities.id')
            ->paginate(20, ['lead_activities.id', 'lead_activities.type', 'lead_activities.outcome', 'lead_activities.remarks', 'lead_activities.created_at', 'users.name as recorded_by'], 'activity_page')
            ->through(function ($row) {
                $row->created_at = Carbon::parse($row->created_at, config('app.timezone'))->toIso8601String();

                return $row;
            });
        $data['enquiries'] = DB::table('lead_enquiries')->where('lead_id', $id)->latest('id')->paginate(20, ['*'], 'history_page')->through(function ($row) {
            $row->metadata = MobileLeadResource::metadataObject(json_decode($row->metadata ?? '{}', true));
            $row->created_at = Carbon::parse($row->created_at, config('app.timezone'))->toIso8601String();

            return $row;
        });

        return $data;
    }

    public function assignees(Request $request)
    {
        abort_unless($request->user()->hasPermission('lead.create') || $request->user()->hasPermission('lead.assign'), 403);

        return ['data' => User::assignableTo($request->user())->with('team')->where('is_active', true)->whereNotIn('role', ['admin', 'super_admin'])->orderBy('name')->get()->map(fn (User $user) => [
            'id' => $user->id, 'name' => $user->name, 'role' => $user->role,
            'label' => $user->assignmentLabel(), 'eligible' => $user->assignmentUnavailableReason() === null,
        ])];
    }

    public function createLead(Request $request, LeadIntakeService $service)
    {
        abort_unless($request->user()->hasPermission('lead.create'), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'phone' => ['required', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:254'], 'source' => ['required', Rule::in(config('crm.sources'))], 'inquiry' => ['nullable', 'string', 'max:5000'], 'referrer_name' => ['required_if:source,Referral', 'nullable', 'string', 'max:150'], 'assignee_id' => ['nullable', 'integer']]);
        abort_if($request->user()->role === 'receptionist' && $data['source'] !== 'Walk-in', 403);
        $phone = MobileNumber::normalize($data['phone']);
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid mobile number.']);
        }
        $existing = Lead::whereIn('phone_normalized', MobileNumber::variants($phone))->first();
        if ($existing) {
            $visible = Lead::visibleTo($request->user())->whereKey($existing->id)->exists();
            abort_unless($visible, 409, 'This customer is already in the CRM. Ask your manager for access.');
            Gate::authorize('update', $existing);
            DB::table('lead_enquiries')->insert(['lead_id' => $existing->id, 'source' => $data['source'], 'metadata' => json_encode(['enquiry_details' => collect($data)->only(['name', 'phone', 'email', 'inquiry'])->all()]), 'created_at' => now(), 'updated_at' => now()]);

            return ['id' => $existing->id, 'repeat' => true];
        }
        $user = $request->user();
        $assignee = User::assignableTo($user)->findOrFail(($user->isAdmin() || $user->role === 'receptionist') ? ($data['assignee_id'] ?? 0) : $user->id);
        $lead = DB::transaction(function () use ($service, $data, $phone, $assignee, $user) {
            $lead = $service->create(['name' => $data['name'], 'phone' => $data['phone'], 'phone_normalized' => $phone, 'email' => $data['email'] ?? '', 'source' => $data['source'], 'inquiry' => $data['inquiry'] ?? '', 'campaign' => ''], $assignee, $user);
            if ($data['source'] === 'Referral') {
                DB::table('referrals')->insert(['lead_id' => $lead->id, 'name' => $data['referrer_name'], 'created_at' => now(), 'updated_at' => now()]);
            }
            if ($data['source'] === 'Walk-in') {
                DB::table('visitors')->insert(['lead_id' => $lead->id, 'created_by' => $user->id, 'visited_at' => now(), 'remarks' => $data['inquiry'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            }

            return $lead;
        });

        return response()->json(['id' => $lead->id, 'repeat' => false], 201);
    }

    public function note(Request $request, int $id, FollowupService $service)
    {
        $lead = Lead::visibleTo($request->user())->findOrFail($id);
        Gate::authorize('update', $lead);
        $data = $request->validate(['remarks' => ['required', 'string', 'max:5000'], 'outcome' => ['required', Rule::in(['Not reachable', 'Call back requested', 'Interested', 'Not interested', 'Wrong number', 'Already purchased', 'Budget mismatch', 'Other'])]]);
        $activityId = DB::transaction(function () use ($lead, $data, $request) {
            $activityId = DB::table('lead_activities')->insertGetId(['lead_id' => $lead->id, 'user_id' => $request->user()->id, 'type' => 'Call', 'outcome' => $data['outcome'], 'remarks' => $data['remarks'], 'created_at' => now()]);
            $lead->forceFill(['disposition' => $data['outcome']])->save();

            return $activityId;
        });

        return ['saved' => true, 'activity_id' => $activityId];
    }

    public function status(Request $request, int $id, AuditService $audit)
    {
        $lead = Lead::visibleTo($request->user())->findOrFail($id);
        Gate::authorize('update', $lead);
        $data = $request->validate(['status' => ['required', Rule::in(config('crm.statuses'))], 'lost_reason' => ['required_if:status,Lost', 'nullable', 'string', 'max:2000']]);
        DB::transaction(function () use ($lead, $data, $audit) {
            $lead = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            $before = $lead->status;
            $stage = match ($data['status']) {
                'New' => 'NEW','Contacted' => 'CONTACTED','Qualified' => 'INTERESTED','Won' => 'CLOSED_WON','Lost' => 'CLOSED_LOST'
            };
            $lead->update(['status' => $data['status'], 'stage' => $stage] + (isset($data['lost_reason']) ? ['lost_reason' => $data['lost_reason']] : []));
            $audit->record('lead.status', $lead, ['before' => $before, 'after' => $data['status'], 'origin' => 'mobile']);
        });

        return ['saved' => true];
    }

    public function followups(Request $request)
    {
        $filter = $request->validate(['filter' => ['nullable', Rule::in(['all', 'today', 'upcoming', 'overdue', 'completed', 'cancelled'])], 'date' => ['nullable', 'date_format:Y-m-d']]);

        return FollowupTask::visibleTo($request->user())->with('lead:id,name,phone')->when($request->query('filter') === 'today', fn ($q) => $q->whereDate('due_at', today()))->when($request->query('filter') === 'overdue', fn ($q) => $q->where('due_at', '<', now()))->when($request->query('filter') === 'upcoming', fn ($q) => $q->where('due_at', '>=', now()))->when($request->date, fn ($q) => $q->whereDate('due_at', $request->date))->where('status', match ($request->query('filter')) {
            'completed' => 'COMPLETED','cancelled' => 'CANCELLED',default => 'PENDING'
        })->orderBy('due_at')->paginate(30);
    }

    public function schedule(Request $request, FollowupService $service)
    {
        $data = $request->validate(['lead_id' => ['required', 'integer'], 'due_at' => ['required', 'date', 'after:now'], 'type' => ['required', Rule::in(['Call', 'WhatsApp', 'SMS', 'Email', 'Meeting', 'Site Visit', 'Other'])], 'remarks' => ['nullable', 'string', 'max:5000']]);
        $lead = Lead::visibleTo($request->user())->findOrFail($data['lead_id']);
        Gate::authorize('update', $lead);
        $data['due_at'] = Carbon::parse($data['due_at'])->setTimezone(config('app.timezone'))->toDateTimeString();

        return response()->json($service->schedule($lead, $data, $request->user()), 201);
    }

    public function task(Request $request, int $id, FollowupService $service)
    {
        $task = FollowupTask::visibleTo($request->user())->with('lead')->findOrFail($id);
        if ($request->filled('expected_updated_at')) {
            abort_unless(Carbon::parse($request->input('expected_updated_at'))->equalTo($task->updated_at), 409, 'Task changed. Reload before retrying.');
        }
        Gate::authorize('update', $task->lead);
        $data = $request->validate(['action' => ['required', Rule::in(['complete', 'cancel', 'reschedule'])], 'due_at' => ['required_if:action,reschedule', 'nullable', 'date', 'after:now'], 'outcome' => ['required_if:action,complete', 'nullable', Rule::in(['Not reachable', 'Call back requested', 'Interested', 'Not interested', 'Wrong number', 'Already purchased', 'Budget mismatch', 'Other'])], 'remarks' => ['nullable', 'string', 'max:5000']]);
        if (! empty($data['due_at'])) {
            $data['due_at'] = Carbon::parse($data['due_at'])->setTimezone(config('app.timezone'))->toDateTimeString();
        }
        if ($request->filled('expected_updated_at')) {
            $data['expected_updated_at'] = $request->validate(['expected_updated_at' => ['date']])['expected_updated_at'];
        }
        if ($request->filled('expected_version')) {
            $data['expected_version'] = $request->validate(['expected_version' => ['integer', 'min:1']])['expected_version'];
        }
        $service->transition($task, $data, $request->user());

        return ['saved' => true];
    }

    public function projects(Request $request)
    {
        return Project::visibleTo($request->user())->where('is_active', true)->orderBy('name')->paginate(50, ['id', 'name', 'location', 'city', 'type', 'price_per_sqft']);
    }

    public function scheduleVisit(Request $request, AuditService $audit)
    {
        $data = $request->validate(['lead_id' => ['required', 'integer'], 'project_id' => ['required', 'integer'], 'scheduled_at' => ['required', 'date', 'after:now'], 'notes' => ['nullable', 'string', 'max:5000']]);
        $lead = Lead::visibleTo($request->user())->findOrFail($data['lead_id']);
        Gate::authorize('update', $lead);
        Project::visibleTo($request->user())->where('is_active', true)->findOrFail($data['project_id']);
        abort_unless($lead->assigned_user_id, 422, 'Assign an executive to this lead first.');
        $data['scheduled_at'] = Carbon::parse($data['scheduled_at'])->setTimezone(config('app.timezone'))->toDateTimeString();
        $visit = DB::transaction(function () use ($data, $lead, $audit) {
            $visit = SiteVisit::create($data + ['assigned_user_id' => $lead->assigned_user_id, 'transport_required' => false]);
            $audit->record('visit.scheduled', $visit, $data + ['origin' => 'mobile']);
            $visit->assignee->notify(new CrmNotification('Site visit scheduled: '.$lead->lead_number, '/visits'));

            return $visit;
        });

        return response()->json($visit, 201);
    }

    public function visits(Request $request)
    {
        $request->validate(['filter' => ['nullable', Rule::in(['all', 'today', 'upcoming', 'overdue', 'completed', 'cancelled'])], 'date' => ['nullable', 'date_format:Y-m-d']]);

        return SiteVisit::visibleTo($request->user())->with(['lead:id,name,phone', 'project:id,name'])->where('status', match ($request->query('filter')) {
            'completed' => 'COMPLETED','cancelled' => 'CANCELLED',default => 'SCHEDULED'
        })->when($request->query('filter') === 'today', fn ($q) => $q->whereDate('scheduled_at', today()))->when($request->query('filter') === 'overdue', fn ($q) => $q->where('scheduled_at', '<', now()))->when($request->query('filter') === 'upcoming', fn ($q) => $q->where('scheduled_at', '>=', now()))->when($request->date, fn ($q) => $q->whereDate('scheduled_at', $request->date))->orderBy('scheduled_at')->paginate(30);
    }

    public function visit(Request $request, int $id, AuditService $audit)
    {
        $visit = SiteVisit::visibleTo($request->user())->with('lead')->findOrFail($id);
        Gate::authorize('update', $visit->lead);
        $data = $request->validate(['status' => ['required', Rule::in(['COMPLETED', 'CANCELLED', 'SCHEDULED'])], 'scheduled_at' => ['required_if:status,SCHEDULED', 'nullable', 'date', 'after:now'], 'feedback' => ['required_if:status,COMPLETED', 'nullable', 'string', 'max:5000']]);
        if (! empty($data['scheduled_at'])) {
            $data['scheduled_at'] = Carbon::parse($data['scheduled_at'])->setTimezone(config('app.timezone'))->toDateTimeString();
        }
        DB::transaction(function () use ($visit, $data, $audit) {
            $locked = SiteVisit::whereKey($visit->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'SCHEDULED', 422, 'Visit has already been updated.');
            $locked->update($data);
            $audit->record('visit.updated', $locked, $data + ['origin' => 'mobile']);
        });

        return ['saved' => true];
    }
}
