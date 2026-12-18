<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\User;
use App\Notifications\CrmNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeadIntakeService
{
    public function createUnassigned(array $data, string $reason): Lead
    {
        return DB::transaction(function () use ($data, $reason) {
            $lead = Lead::create(array_merge($data, ['assigned_user_id' => null, 'created_by' => null]));
            app(AuditService::class)->record('lead.awaiting_assignment', $lead, ['reason' => $reason]);
            foreach (User::where('is_active', true)->whereIn('role', ['admin', 'super_admin'])->get() as $admin) {
                $admin->notify(new CrmNotification('Lead awaiting assignment: '.$lead->lead_number, '/leads/'.$lead->id));
            }
            return $lead;
        });
    }

    public function create(array $data, User $assignee, ?User $actor = null): Lead
    {
        return DB::transaction(function () use ($data, $assignee, $actor) {
            $assignee = User::whereKey($assignee->id)->lockForUpdate()->firstOrFail();
            if (! $assignee->is_active || ! $assignee->is_available || ! $assignee->team?->is_active || ! in_array($assignee->role, ['member', 'sales_executive', 'team_leader', 'sales_manager'], true)) {
                throw ValidationException::withMessages(['assignee_id' => 'Choose an available executive in an active team.']);
            }
            if ($assignee->assignedLeads()->whereNotIn('stage', ['CLOSED_WON', 'CLOSED_LOST', 'DISQUALIFIED'])->count() >= $assignee->assignment_capacity) {
                throw ValidationException::withMessages(['assignee_id' => 'Executive assignment capacity reached.']);
            }
            if (! empty($data['project_id']) && ! DB::table('project_teams')->where('project_id', $data['project_id'])->where('team_id', $assignee->team_id)->exists()) {
                throw ValidationException::withMessages(['project_id' => 'The executive team must be mapped to this project.']);
            }
            $lead = Lead::create(array_merge($data, ['team_id' => $assignee->team_id, 'assigned_user_id' => $assignee->id, 'created_by' => $actor?->id]));
            DB::table('lead_assignments')->insert(['lead_id' => $lead->id, 'to_user_id' => $assignee->id, 'actor_id' => $actor?->id, 'method' => 'initial', 'reason' => 'Initial lead intake', 'idempotency_key' => 'initial:'.$lead->id, 'created_at' => now(), 'updated_at' => now()]);
            $assignee->notify(new CrmNotification('New lead assigned: '.$lead->lead_number, '/leads/'.$lead->id));
            app(AuditService::class)->record('lead.created', $lead, ['source' => $lead->source, 'assigned_user_id' => $assignee->id]);

            return $lead;
        }, 3);
    }
}
