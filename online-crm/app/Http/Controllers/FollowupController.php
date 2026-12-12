<?php

namespace App\Http\Controllers;

use App\Models\FollowupTask;
use App\Models\Lead;
use App\Services\FollowupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class FollowupController extends Controller
{
    public function index(Request $request)
    {
        abort_if($request->user()->role === 'receptionist', 403);
        $data = $request->validate(['queue' => ['nullable', Rule::in(['today', 'tomorrow', 'week', 'overdue', 'upcoming', 'completed', 'all'])], 'lead_id' => ['nullable', 'integer']]);
        $queue = $data['queue'] ?? 'today';
        $tasks = FollowupTask::visibleTo($request->user())->with(['lead', 'assignee']);
        if ($queue !== 'all') {
            $tasks->where('status', $queue === 'completed' ? 'COMPLETED' : 'PENDING');
        }
        match ($queue) {
            'today' => $tasks->whereBetween('due_at', [today(), today()->endOfDay()]),
            'tomorrow' => $tasks->whereBetween('due_at', [today()->addDay(), today()->addDay()->endOfDay()]),
            'week' => $tasks->whereBetween('due_at', [today()->startOfWeek(), today()->endOfWeek()]),
            'overdue' => $tasks->where('due_at', '<', now()),
            'upcoming' => $tasks->where('due_at', '>', now()),
            default => null,
        };
        $history = collect();
        if (! empty($data['lead_id'])) {
            $lead = Lead::visibleTo($request->user())->findOrFail($data['lead_id']);
            $tasks->where('lead_id', $lead->id);
            $history = DB::table('lead_activities')->where('lead_id', $lead->id)->orderByDesc('id')->paginate(20, ['*'], 'history_page');
        }

        return view('followups.index', ['tasks' => $tasks->orderBy('due_at')->paginate(20)->withQueryString(), 'leads' => Lead::visibleTo($request->user())->orderByDesc('id')->limit(100)->get(), 'history' => $history, 'queue' => $queue]);
    }

    public function store(Request $request, FollowupService $service)
    {
        $data = $request->validate(['lead_id' => ['required', 'integer'], 'due_at' => ['required', 'date', 'after:now'], 'type' => ['required', Rule::in(['Call', 'WhatsApp', 'SMS', 'Email', 'Meeting', 'Site Visit', 'Other'])], 'remarks' => ['nullable', 'string', 'max:5000']]);
        $lead = Lead::visibleTo($request->user())->findOrFail($data['lead_id']);
        Gate::authorize('update', $lead);
        $service->schedule($lead, $data, $request->user());

        return back()->with('notice', 'Follow-up scheduled.');
    }

    public function update(Request $request, FollowupTask $task, FollowupService $service)
    {
        Gate::authorize('update', $task->lead);
        $data = $request->validate(['action' => ['required', Rule::in(['complete', 'cancel', 'reschedule'])], 'due_at' => ['required_if:action,reschedule', 'nullable', 'date', 'after:now'], 'outcome' => ['required_if:action,complete', 'nullable', Rule::in(['Not reachable', 'Call back requested', 'Interested', 'Not interested', 'Wrong number', 'Already purchased', 'Budget mismatch', 'Other'])], 'remarks' => ['nullable', 'string', 'max:5000'], 'next_due_at' => ['nullable', 'date', 'after:now']]);
        $service->transition($task, $data, $request->user());

        return back()->with('notice', 'Follow-up updated; history recorded.');
    }
}
