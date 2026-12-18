<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Services\AssignmentService;
use App\Services\AuditService;
use App\Services\DistributionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class LeadDetailController extends Controller
{
    public function show(Request $request, Lead $lead)
    {
        Lead::visibleTo($request->user())->findOrFail($lead->id);

        return view('leads.show', [
            'lead' => $lead->load(['assignee', 'team']),
            'callHistoryAvailable' => Schema::hasTable('agent_calls'),
            'callHistory' => Schema::hasTable('agent_calls')
                ? DB::table('agent_calls')->leftJoin('users', 'users.id', '=', 'agent_calls.user_id')
                    ->where('agent_calls.lead_id', $lead->id)->orderByDesc('agent_calls.started_at')->orderByDesc('agent_calls.id')
                    ->limit(10)->get(['agent_calls.started_at', 'agent_calls.dial_status', 'agent_calls.result', 'agent_calls.duration_seconds', 'agent_calls.completed_at', 'users.name as employee_name'])
                : collect(),
            'customer' => Customer::find($lead->customer_id),
            'enquiries' => DB::table('lead_enquiries')->where('lead_id', $lead->id)->orderByDesc('created_at')->orderByDesc('id')->paginate(10, ['*'], 'enquiries_page'),
            'activities' => DB::table('lead_activities')->leftJoin('users', 'users.id', '=', 'lead_activities.user_id')->where('lead_activities.lead_id', $lead->id)->orderByDesc('lead_activities.id')->paginate(20, ['lead_activities.*', 'users.name as recorded_by'], 'activities_page'),
            'transfers' => DB::table('lead_assignments')->where('lead_id', $lead->id)->latest()->paginate(10, ['*'], 'transfers_page'),
            'projects' => Project::visibleTo($request->user())->where('is_active', true)->get(),
            'teams' => Team::visibleTo($request->user())->where('is_active', true)->get(),
            'executives' => $request->user()->can('assign-leads') ? User::assignableTo($request->user())->with('team')->where('is_active', true)->whereNotIn('role', ['admin', 'super_admin'])->get() : collect(),
        ]);
    }

    public function update(Request $request, Lead $lead, AuditService $audit)
    {
        Gate::authorize('update', $lead);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'email' => ['nullable', 'email', 'max:254'],
            'stage' => ['required', Rule::in(config('crm.stages'))], 'priority' => ['required', Rule::in(['Low', 'Medium', 'High', 'Hot'])],
            'project_id' => ['nullable', 'integer'], 'budget_min' => ['nullable', 'numeric', 'min:0', 'max:99999999999999.99', 'decimal:0,2'],
            'budget_max' => ['nullable', 'numeric', 'min:0', 'gte:budget_min', 'max:99999999999999.99', 'decimal:0,2'],
            'plot_size' => ['nullable', 'string', 'max:100'], 'facing' => ['nullable', 'string', 'max:50'],
            'preferred_location' => ['nullable', 'string', 'max:200'], 'purchase_timeline' => ['nullable', 'string', 'max:100'],
            'inquiry' => ['nullable', 'string', 'max:5000'], 'lost_reason' => ['required_if:stage,CLOSED_LOST', 'nullable', 'string', 'max:3000'],
        ]);
        if (! empty($data['project_id'])) {
            $project = Project::visibleTo($request->user())->findOrFail($data['project_id']);
            if ($lead->team_id && ! $project->teams()->where('teams.id', $lead->team_id)->exists()) {
                return back()->withErrors(['project_id' => 'Map the assigned team to this project first.']);
            }
        }
        DB::transaction(function () use ($data, $lead, $audit) {
            $lead = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            $before = $lead->getAttributes();
            $data['status'] = match ($data['stage']) {
                'NEW', 'CONTACT_ATTEMPTED' => 'New', 'CLOSED_WON' => 'Won', 'CLOSED_LOST', 'DISQUALIFIED' => 'Lost', 'CONTACTED' => 'Contacted', default => 'Qualified'
            };
            $lead->update($data);
            $audit->record('lead.updated', $lead, ['before' => $before, 'after' => $data]);
            DB::table('lead_activities')->insert(['lead_id' => $lead->id, 'user_id' => auth()->id(), 'type' => 'lead.updated', 'remarks' => 'Stage: '.$before['stage'].' ? '.$data['stage'].'. '.($data['lost_reason'] ?? ''), 'created_at' => now()]);
        });

        return back()->with('notice', 'Lead updated with audit history.');
    }

    public function assign(Request $request, Lead $lead, AssignmentService $service)
    {
        Gate::authorize('assign-leads');
        $data = $request->validate(['assigned_user_id' => ['required', 'integer', 'exists:users,id'], 'reason' => ['nullable', 'string', 'max:3000'], 'idempotency_key' => ['required', 'uuid']]);
        $service->assign($lead, User::findOrFail($data['assigned_user_id']), $request->user(), ($data['reason'] ?? 'Manual assignment'), $data['idempotency_key']);

        return back()->with('notice', 'Lead transferred; pending tasks and scheduled visits moved to the new executive.');
    }

    public function distribute(Request $request, Lead $lead, DistributionService $service)
    {
        Gate::authorize('assign-leads');
        Lead::visibleTo($request->user())->findOrFail($lead->id);
        $data = $request->validate(['team_id' => ['required', 'integer', 'exists:teams,id'], 'strategy' => ['required', Rule::in(['round_robin', 'least_active'])], 'idempotency_key' => ['required', 'uuid']]);
        $service->distribute($lead, Team::visibleTo($request->user())->findOrFail($data['team_id']), $request->user(), $data['strategy'], $data['idempotency_key']);

        return back()->with('notice', 'Lead distributed and assignment history recorded.');
    }

    public function enquiry(Request $request, Lead $lead)
    {
        Gate::authorize('update', $lead);
        $data = $request->validate(['source' => ['required', Rule::in(config('crm.sources'))], 'campaign' => ['nullable', 'string', 'max:200'], 'external_id' => ['nullable', 'string', 'max:200']]);
        DB::table('lead_enquiries')->insert($data + ['lead_id' => $lead->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('notice', 'Repeat enquiry recorded. Original source preserved.');
    }
}
