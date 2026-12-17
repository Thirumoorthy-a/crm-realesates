<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\TeamController;
use App\Models\Branch;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\Team;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->isAdmin(), 403);
    }

    public function directory(Request $request)
    {
        $this->authorizeAdmin($request);
        return [
            'employees' => User::with('team:id,name')->withCount('assignedLeads')->orderBy('name')->get()
                ->map(fn ($user) => $user->only(['id', 'name', 'email', 'role', 'team_id', 'branch_id', 'is_active', 'is_available', 'assignment_capacity', 'assigned_leads_count'])
                    + ['team_name' => $user->team?->name, 'managed_branch_ids' => \Illuminate\Support\Facades\DB::table('branch_user')->where('user_id', $user->id)->pluck('branch_id')->all()]),
            'teams' => Team::withCount('members')->orderBy('name')->get(['id', 'name', 'branch_id', 'leader_id', 'is_active']),
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'roles' => collect(config('roles'))->except($request->user()->role === 'super_admin' ? [] : ['super_admin'])->all(),
            'can_manage_staff' => $request->user()->hasPermission('staff.manage'),
            'can_manage_teams' => $request->user()->hasPermission('team.manage'),
        ];
    }

    public function createEmployee(Request $request, EmployeeController $controller, AuditService $audit)
    {
        $this->authorizeAdmin($request);
        return $controller->store($request, $audit);
    }

    public function updateEmployee(Request $request, User $employee, EmployeeController $controller, AuditService $audit)
    {
        $this->authorizeAdmin($request);
        return $controller->update($request, $employee, $audit);
    }

    public function deleteEmployee(Request $request, User $employee, EmployeeController $controller, AuditService $audit)
    {
        $this->authorizeAdmin($request);
        return $controller->destroy($request, $employee, $audit);
    }

    public function createTeam(Request $request, TeamController $controller)
    {
        $this->authorizeAdmin($request);
        return $controller->storeTeam($request);
    }

    public function updateTeam(Request $request, Team $team, TeamController $controller, AuditService $audit)
    {
        $this->authorizeAdmin($request);
        return $controller->updateTeam($request, $team, $audit);
    }

    public function integrations(Request $request)
    {
        $this->authorizeAdmin($request);
        \Illuminate\Support\Facades\Gate::authorize('manage-company');
        return [
            'accounts' => IntegrationAccount::orderBy('name')->get()->map(fn ($account) => [
                'id' => $account->id, 'name' => $account->name, 'provider' => $account->provider,
                'status' => $account->status, 'is_active' => (bool) $account->is_active,
                'assigned_user_id' => $account->assigned_user_id,
            ]),
            // Never serialize encrypted payloads, credentials, sender details or raw errors.
            'events' => IntegrationEvent::orderByDesc('id')->limit(50)->get(['id', 'integration_account_id', 'status', 'created_at', 'processed_at', 'lead_id']),
        ];
    }
}
