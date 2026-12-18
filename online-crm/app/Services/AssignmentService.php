<?php

namespace App\Services;

use App\Models\FollowupTask;
use App\Models\Lead;
use App\Models\SiteVisit;
use App\Models\User;
use App\Notifications\CrmNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignmentService
{
    public function assign(Lead $lead, User $target, User $actor, string $reason, string $key, bool $onlyUnassigned = false): void
    {
        abort_unless($actor->hasPermission('lead.assign') && Lead::visibleTo($actor)->whereKey($lead->id)->exists() && User::assignableTo($actor)->whereKey($target->id)->exists(), 403);
        DB::transaction(function () use ($lead, $target, $actor, $reason, $key, $onlyUnassigned) {
            $lead = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('lead_assignments')->where('idempotency_key', $key)->first();
            if ($existing) {
                if ($existing->lead_id !== $lead->id || $existing->to_user_id !== $target->id || $existing->actor_id !== $actor->id) {
                    throw ValidationException::withMessages(['assignment' => 'This request key has already been used.']);
                }

                return;
            }
            abort_if($onlyUnassigned && $lead->assigned_user_id !== null, 409, 'This lead has already been assigned. Refresh the lead list.');
            $target = User::whereKey($target->id)->lockForUpdate()->firstOrFail();
            if (! $target->is_active || ! $target->is_available || ! in_array($target->role, ['member', 'sales_executive', 'team_leader', 'sales_manager'], true) || ! $target->team?->is_active) {
                throw ValidationException::withMessages(['assigned_user_id' => 'Choose an available executive in an active team.']);
            }
            if ($lead->project_id && ! DB::table('project_teams')->where('project_id', $lead->project_id)->where('team_id', $target->team_id)->exists()) {
                throw ValidationException::withMessages(['assigned_user_id' => 'Executive team is not mapped to this project.']);
            }
            if ($target->assignedLeads()->whereNotIn('stage', ['CLOSED_WON', 'CLOSED_LOST', 'DISQUALIFIED'])->where('id', '!=', $lead->id)->count() >= $target->assignment_capacity) {
                throw ValidationException::withMessages(['assigned_user_id' => 'Executive has reached assignment capacity.']);
            }
            DB::table('lead_assignments')->insert(['lead_id' => $lead->id, 'from_user_id' => $lead->assigned_user_id, 'to_user_id' => $target->id, 'actor_id' => $actor->id, 'reason' => $reason, 'method' => 'manual', 'idempotency_key' => $key, 'created_at' => now(), 'updated_at' => now()]);
            $target->notify(new CrmNotification('Lead assigned: '.$lead->lead_number, '/leads/'.$lead->id));
            $lead->update(['assigned_user_id' => $target->id, 'team_id' => $target->team_id]);
            foreach (FollowupTask::where('lead_id', $lead->id)->where('status', 'PENDING')->get() as $task) {
                $task->update(['assigned_user_id' => $target->id]);
            }
            foreach (SiteVisit::where('lead_id', $lead->id)->where('status', 'SCHEDULED')->get() as $visit) {
                $visit->update(['assigned_user_id' => $target->id]);
            }
            app(AuditService::class)->record('lead.assigned', $lead, ['to_user_id' => $target->id, 'reason' => $reason]);
        });
    }
}
