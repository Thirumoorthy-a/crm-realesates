<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Team;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeamController extends Controller
{
    public function index(): View
    {
        Gate::authorize('manage-team');

        return view('teams.index', [
            'company' => \App\Models\Company::find(1),
            'branches' => Branch::where('is_active', true)->when(! auth()->user()->isAdmin(), fn ($q) => $q->whereIn('id', auth()->user()->branchIds()))->get(),
            'leaders' => User::staffVisibleTo(auth()->user())->whereIn('role', ['team_leader', 'sales_manager'])->where('is_active', true)->get(),
            'teams' => Team::visibleTo(auth()->user())->withCount('members')->orderBy('name')->get(),
            'members' => User::staffVisibleTo(auth()->user())->with('team:id,name')->orderBy('name')->get(),
        ]);
    }

    public function storeTeam(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        Gate::authorize('manage-team');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:teams,name'],
            'branch_id' => [$request->user()->isAdmin() ? 'nullable' : 'required', 'integer', 'exists:branches,id'],
        ]);
        if (! $request->user()->isAdmin()) {
            abort_unless(in_array((int) $validated['branch_id'], $request->user()->branchIds()), 403);
        }
        Team::create($validated);

        return $request->is('api/*') ? response()->json(['saved' => true], 201) : back()->with('notice', 'Team created.');
    }

    public function updateTeam(Request $request, Team $team, AuditService $audit): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        Gate::authorize('manage-team');
        Team::visibleTo($request->user())->findOrFail($team->id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('teams')->ignore($team)],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('is_active', true)],
            'leader_id' => ['nullable', Rule::exists('users', 'id')->where('is_active', true)->where('team_id', $team->id)->whereIn('role', ['team_leader', 'sales_manager'])],
            'is_active' => ['required', 'boolean'],
        ]);
        if (! $request->user()->isAdmin()) {
            abort_unless(in_array((int) ($data['branch_id'] ?? 0), $request->user()->branchIds()), 403);
        }
        DB::transaction(function () use ($team, $data, $audit) {
            $before = $team->getAttributes();
            $team->update($data);
            $audit->record('team.updated', $team, ['before' => $before, 'after' => $data]);
        });

        return $request->is('api/*') ? response()->json(['saved' => true]) : back()->with('notice', 'Team updated.');
    }

    public function storeMember(Request $request): RedirectResponse
    {
        Gate::authorize('manage-team');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:254', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'team_id' => ['required', 'integer', Rule::exists('teams', 'id')->where('is_active', true)],
        ]);
        Team::visibleTo($request->user())->findOrFail($validated['team_id']);
        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => 'member',
            'team_id' => $validated['team_id'],
            'is_active' => true,
        ]);

        return back()->with('notice', 'Team member account created.');
    }

    public function toggleMember(User $member): RedirectResponse
    {
        Gate::authorize('manage-team');
        User::staffVisibleTo(auth()->user())->findOrFail($member->id);
        abort_unless(in_array($member->role, ['member', 'sales_executive'], true), 404);
        $member->update(['is_active' => ! $member->is_active]);

        return back()->with('notice', 'Team member status updated.');
    }
}
