<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\FollowupTask;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class CallReportController extends Controller
{
    public function start(Request $request, int $id)
    {
        abort_unless(Schema::hasTable('agent_calls'), 503, 'Call tracking setup is pending. Ask the administrator to import CALL_REPORTS_SETUP.sql.');
        $lead = Lead::visibleTo($request->user())->findOrFail($id);
        Gate::authorize('update', $lead);
        $data = $request->validate([
            'client_id' => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]{16,100}$/D'],
            'dial_status' => ['required', Rule::in(['DIALLED', 'LAUNCH_FAILED'])],
        ]);
        $call = DB::transaction(function () use ($data, $request, $lead) {
            DB::table('agent_calls')->insertOrIgnore($data + ['user_id' => $request->user()->id, 'lead_id' => $lead->id, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $call = DB::table('agent_calls')->where('client_id', $data['client_id'])->first();
            abort_unless($call && $call->user_id === $request->user()->id && $call->lead_id === $lead->id && $call->dial_status === $data['dial_status'], 409, 'Call reference already used.');

            return $call;
        });

        return response()->json(['saved' => true, 'client_id' => $call->client_id]);
    }

    public function complete(Request $request, int $id, string $clientId)
    {
        abort_unless(Schema::hasTable('agent_calls'), 503, 'Call tracking setup is pending. Ask the administrator to import CALL_REPORTS_SETUP.sql.');
        $lead = Lead::visibleTo($request->user())->findOrFail($id);
        Gate::authorize('update', $lead);
        $data = $request->validate([
            'result' => ['required', Rule::in(['CONNECTED', 'NO_ANSWER', 'BUSY', 'CANCELLED', 'WRONG_NUMBER'])],
            'duration_seconds' => ['required_if:result,CONNECTED', 'nullable', 'integer', 'min:0', 'max:86400'],
            'remarks' => ['required', 'string', 'max:5000'],
            'outcome' => ['nullable', Rule::in(['Not reachable', 'Call back requested', 'Interested', 'Not interested', 'Wrong number', 'Already purchased', 'Budget mismatch', 'Other'])],
        ]);
        DB::transaction(function () use ($request, $id, $clientId, $data) {
            $call = DB::table('agent_calls')->where('client_id', $clientId)->where('lead_id', $id)->where('user_id', $request->user()->id)->lockForUpdate()->first();
            abort_unless($call, 404);
            abort_unless($call->dial_status === 'DIALLED', 422, 'The dialler did not open for this attempt.');
            if ($call->completed_at) {
                abort_unless($call->result === $data['result'] && (int) $call->duration_seconds === ($data['result'] === 'CONNECTED' ? (int) $data['duration_seconds'] : 0), 409, 'This call already has a different confirmed result.');
                return;
            }
            $seconds = $data['result'] === 'CONNECTED' ? (int) $data['duration_seconds'] : 0;
            DB::table('agent_calls')->where('id', $call->id)->update(['result' => $data['result'], 'duration_seconds' => $seconds, 'completed_at' => now(), 'updated_at' => now()]);
            DB::table('lead_activities')->insert(['lead_id' => $id, 'user_id' => $request->user()->id, 'type' => 'Call', 'outcome' => $data['outcome'] ?? $data['result'], 'remarks' => $data['remarks'].' [Employee-confirmed result: '.$data['result'].'; talk time: '.$seconds.' seconds]', 'created_at' => now()]);
            if (! empty($data['outcome'])) {
                Lead::findOrFail($id)->forceFill(['disposition' => $data['outcome']])->save();
            }
        });

        return $request->expectsJson() ? response()->json(['saved' => true]) : back()->with('notice', 'Call result saved.');
    }

    public function report(Request $request)
    {
        if (! Schema::hasTable('agent_calls')) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Call tracking setup is pending. Ask the administrator to import CALL_REPORTS_SETUP.sql.'], 503);
            }

            return view('reports.calls-setup');
        }
        $filters = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'employee_id' => ['nullable', 'integer'], 'period' => ['nullable', Rule::in(['hourly', 'daily', 'monthly'])]]);
        $period = $filters['period'] ?? 'hourly';
        $defaultFrom = $period === 'monthly' ? today()->startOfYear() : ($period === 'daily' ? today()->startOfMonth() : today());
        $from = Carbon::parse($filters['from'] ?? $defaultFrom->toDateString())->startOfDay();
        $to = Carbon::parse($filters['to'] ?? today()->toDateString())->endOfDay();
        $staff = ($request->user()->isAdmin() || in_array($request->user()->role, ['sales_manager', 'team_leader'], true))
            ? User::assignableTo($request->user())->select('id', 'name')->get()
            : User::whereKey($request->user()->id)->select('id', 'name')->get();
        $q = DB::table('agent_calls')->whereIn('user_id', $staff->pluck('id'))->whereBetween('started_at', [$from, $to]);
        if (! empty($filters['employee_id'])) {
            abort_unless($staff->contains('id', (int) $filters['employee_id']), 403);
            $q->where('user_id', $filters['employee_id']);
        }
        $aggregate = fn ($query) => $query->selectRaw("COUNT(CASE WHEN dial_status='DIALLED' THEN 1 END) AS attempted, COUNT(CASE WHEN result='CONNECTED' THEN 1 END) AS connected, COALESCE(SUM(CASE WHEN result='CONNECTED' THEN duration_seconds ELSE 0 END),0) AS talk_seconds, COALESCE(AVG(CASE WHEN result='CONNECTED' THEN duration_seconds END),0) AS average_seconds, COUNT(CASE WHEN dial_status='DIALLED' AND completed_at IS NULL THEN 1 END) AS unconfirmed");
        $summary = $aggregate(clone $q)->first();
        $employees = $aggregate((clone $q)->join('users', 'users.id', '=', 'agent_calls.user_id'))->addSelect('users.id', 'users.name')->groupBy('users.id', 'users.name')->get();
        $calls = (clone $q)->leftJoin('leads', 'leads.id', '=', 'agent_calls.lead_id')->leftJoin('users', 'users.id', '=', 'agent_calls.user_id')->select('agent_calls.*', 'users.name as employee_name', 'leads.name as lead_name')->orderByDesc('started_at')->paginate(30);
        $data = ['summary' => $summary, 'employees' => $employees, 'calls' => $calls, 'staff' => $staff, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'employee_id' => $filters['employee_id'] ?? ''];

        if ($request->is('api/*')) {
            return response()->json($data);
        }

        $staffIds = ! empty($filters['employee_id']) ? [(int) $filters['employee_id']] : $staff->pluck('id')->all();
        $followups = FollowupTask::visibleTo($request->user())->whereIn('assigned_user_id', $staffIds)->where('status', 'PENDING');
        $visits = SiteVisit::visibleTo($request->user())->whereIn('assigned_user_id', $staffIds)->where('status', 'SCHEDULED');
        $followupCounts = (clone $followups)->select('assigned_user_id')
            ->selectRaw('COUNT(*) as pending')
            ->selectRaw('SUM(CASE WHEN due_at < ? THEN 1 ELSE 0 END) as overdue', [now()])
            ->selectRaw('SUM(CASE WHEN due_at >= ? AND due_at <= ? THEN 1 ELSE 0 END) as today', [today(), today()->endOfDay()])
            ->groupBy('assigned_user_id')->get()->keyBy('assigned_user_id');
        $visitCounts = (clone $visits)->select('assigned_user_id')
            ->selectRaw('SUM(CASE WHEN scheduled_at >= ? AND scheduled_at <= ? THEN 1 ELSE 0 END) as today', [today(), today()->endOfDay()])
            ->selectRaw('SUM(CASE WHEN scheduled_at >= ? THEN 1 ELSE 0 END) as upcoming', [now()])
            ->groupBy('assigned_user_id')->get()->keyBy('assigned_user_id');
        $slotLength = match ($period) { 'daily' => 10, 'monthly' => 7, default => 13 };
        $slotExpression = 'SUBSTR(agent_calls.started_at, 1, '.$slotLength.')';
        $hourly = (clone $q)->join('users', 'users.id', '=', 'agent_calls.user_id')
            ->selectRaw('agent_calls.user_id, users.name, '.$slotExpression.' as hour_slot')
            ->selectRaw("COUNT(CASE WHEN dial_status = 'DIALLED' THEN 1 END) as attempted, COUNT(CASE WHEN result = 'CONNECTED' THEN 1 END) as connected, COALESCE(SUM(CASE WHEN result = 'CONNECTED' THEN duration_seconds ELSE 0 END), 0) as talk_seconds")
            ->selectRaw("COUNT(CASE WHEN result = 'NO_ANSWER' THEN 1 END) as no_answer, COUNT(CASE WHEN result = 'BUSY' THEN 1 END) as busy, COUNT(CASE WHEN dial_status = 'DIALLED' AND completed_at IS NULL THEN 1 END) as unconfirmed")
            ->groupBy('agent_calls.user_id', 'users.name', DB::raw($slotExpression))
            ->orderByDesc('hour_slot')->orderBy('users.name')->get();
        $data += [
            'followupCounts' => $followupCounts,
            'visitCounts' => $visitCounts,
            'hourly' => $hourly,
            'period' => $period,
            'selectedStaff' => $staff->whereIn('id', $staffIds),
            'upcomingFollowups' => (clone $followups)->with(['lead', 'assignee'])->orderBy('due_at')->limit(30)->get(),
            'upcomingVisits' => (clone $visits)->with(['lead', 'assignee', 'project'])->where('scheduled_at', '>=', today())->orderBy('scheduled_at')->limit(30)->get(),
        ];

        return view('reports.calls', $data);
    }
}
