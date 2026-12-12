<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Notifications\CrmNotification;
use App\Services\AuditService;
use App\Services\FollowupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SiteVisitController extends Controller
{
    public function index(Request $request)
    {
        abort_if($request->user()->role === 'receptionist', 403);
        $filters = $request->validate(['status' => ['nullable', Rule::in(['SCHEDULED', 'COMPLETED', 'CANCELLED'])], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $visits = SiteVisit::visibleTo($request->user())->with(['lead', 'project', 'assignee']);
        if (! empty($filters['status'])) {
            $visits->where('status', $filters['status']);
        }
        if (! empty($filters['from'])) {
            $visits->whereDate('scheduled_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $visits->whereDate('scheduled_at', '<=', $filters['to']);
        }

        return view('visits.index', ['visits' => $visits->orderBy('scheduled_at')->paginate(20)->withQueryString(), 'leads' => Lead::visibleTo($request->user())->latest()->limit(100)->get(), 'projects' => Project::visibleTo($request->user())->where('is_active', true)->get()]);
    }

    public function store(Request $request, AuditService $audit)
    {
        $data = $request->validate(['lead_id' => ['required', 'integer'], 'project_id' => ['required', 'integer'], 'scheduled_at' => ['required', 'date', 'after:now'], 'pickup_point' => ['nullable', 'string', 'max:250'], 'transport_required' => ['required', 'boolean'], 'notes' => ['nullable', 'string', 'max:5000']]);
        $lead = Lead::visibleTo($request->user())->findOrFail($data['lead_id']);
        Gate::authorize('update', $lead);
        Project::visibleTo($request->user())->where('is_active', true)->findOrFail($data['project_id']);
        DB::transaction(function () use ($data, $lead, $audit) {
            $lead = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            if (! $lead->assigned_user_id) {
                throw ValidationException::withMessages(['lead_id' => 'Assign an executive first.']);
            }
            $visit = SiteVisit::create($data + ['assigned_user_id' => $lead->assigned_user_id]);
            $audit->record('visit.scheduled', $visit, $data);
            $visit->assignee->notify(new CrmNotification('Site visit scheduled: '.$lead->lead_number, '/visits'));
        });

        return back()->with('notice', 'Site visit scheduled.');
    }

    public function update(Request $request, SiteVisit $visit, AuditService $audit)
    {
        Gate::authorize('update', $visit->lead);
        $data = $request->validate(['action' => ['required', Rule::in(['complete', 'cancel', 'reschedule'])], 'scheduled_at' => ['required_if:action,reschedule', 'nullable', 'date', 'after:now'], 'feedback' => ['required_if:action,complete', 'nullable', 'string', 'max:5000'], 'next_due_at' => ['nullable', 'date', 'after:now']]);
        DB::transaction(function () use ($visit, $data, $audit) {
            $visit = SiteVisit::whereKey($visit->id)->lockForUpdate()->firstOrFail();
            if ($visit->status !== 'SCHEDULED') {
                throw ValidationException::withMessages(['action' => 'Only scheduled visits can be changed.']);
            }
            $before = $visit->getAttributes();
            $visit->update($data['action'] === 'reschedule' ? ['scheduled_at' => $data['scheduled_at']] : ['status' => $data['action'] === 'complete' ? 'COMPLETED' : 'CANCELLED', 'feedback' => $data['feedback'] ?? null]);
            $audit->record('visit.'.$data['action'], $visit, ['before' => $before, 'after' => $visit->getAttributes()]);
            if ($data['action'] === 'reschedule') {
                $visit->forceFill(['reminded_at' => null])->save();
            }
            if ($data['action'] === 'complete' && ! empty($data['next_due_at'])) {
                app(FollowupService::class)->schedule($visit->lead, ['type' => 'Call', 'due_at' => $data['next_due_at'], 'remarks' => 'Follow-up after site visit #'.$visit->id], auth()->user());
            }
        });

        return back()->with('notice', 'Site visit updated.');
    }
}
