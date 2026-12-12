<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DistributionService
{
    public function distribute(Lead $lead, Team $team, User $actor, string $strategy, string $key, bool $excludeCurrent = false): void
    {
        DB::transaction(function () use ($lead, $team, $actor, $strategy, $key, $excludeCurrent) {
            $team = Team::whereKey($team->id)->lockForUpdate()->firstOrFail();
            if (! $team->is_active) {
                throw ValidationException::withMessages(['team_id' => 'Team is inactive.']);
            }
            $lead = Lead::whereKey($lead->id)->lockForUpdate()->firstOrFail();
            $previous = DB::table('lead_assignments')->where('idempotency_key', $key)->first();
            if ($previous) {
                if ($previous->lead_id !== $lead->id || $previous->actor_id !== $actor->id) {
                    throw ValidationException::withMessages(['assignment' => 'Request key is already used.']);
                }

                return;
            }
            if ($lead->project_id && ! DB::table('project_teams')->where('project_id', $lead->project_id)->where('team_id', $team->id)->exists()) {
                throw ValidationException::withMessages(['team_id' => 'Team is not mapped to this project.']);
            }
            $users = User::where('team_id', $team->id)->whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])->where('is_active', true)->where('is_available', true)->orderBy('id')->lockForUpdate()->get();
            $candidates = [];
            foreach ($users as $user) {
                if ($excludeCurrent && $user->id === $lead->assigned_user_id) {
                    continue;
                }
                $count = $user->assignedLeads()->whereNotIn('stage', ['CLOSED_WON', 'CLOSED_LOST', 'DISQUALIFIED'])->where('id', '!=', $lead->id)->count();
                if ($count >= $user->assignment_capacity) {
                    continue;
                }
                $last = DB::table('lead_assignments')->where('to_user_id', $user->id)->max('id') ?? 0;
                $candidates[] = ['user' => $user, 'load' => $count, 'last' => $last];
            }
            usort($candidates, fn ($a, $b) => $strategy === 'least_active' ? [$a['load'], $a['last'], $a['user']->id] <=> [$b['load'], $b['last'], $b['user']->id] : [$a['last'], $a['user']->id] <=> [$b['last'], $b['user']->id]);
            if (! $candidates) {
                throw ValidationException::withMessages(['team_id' => 'No available executive with free capacity.']);
            }
            app(AssignmentService::class)->assign($lead, $candidates[0]['user'], $actor, 'Automatic '.$strategy.' distribution in '.$team->name, $key);
            DB::table('lead_assignments')->where('idempotency_key', $key)->update(['method' => $strategy]);
        }, 3);
    }
}
