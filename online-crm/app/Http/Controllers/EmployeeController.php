<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Team;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    private function authorizeDeletion(User $employee): void
    {
        Gate::authorize('manage-staff');
        User::staffVisibleTo(auth()->user())->findOrFail($employee->id);
        abort_if($employee->id === auth()->id(), 403, 'You cannot delete your own account.');
        abort_if($employee->role === 'super_admin' && auth()->user()->role !== 'super_admin', 403);
    }

    public function confirmDelete(User $employee)
    {
        $this->authorizeDeletion($employee);

        return view('company.employee-delete', compact('employee'));
    }

    public function destroy(Request $request, User $employee, AuditService $audit)
    {
        $this->authorizeDeletion($employee);
        $request->validate(['confirmed' => ['accepted']]);
        try {
            DB::transaction(function () use ($employee, $audit) {
                $employee = User::whereKey($employee->id)->lockForUpdate()->firstOrFail();
                if (DB::table('leads')->where('assigned_user_id', $employee->id)->orWhere('created_by', $employee->id)->exists()
                    || DB::table('integration_accounts')->where('assigned_user_id', $employee->id)->exists()
                    || DB::table('teams')->where('leader_id', $employee->id)->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['employee' => 'This employee is linked to CRM records. Reassign their work or disable their account to preserve history.']);
                }
                $audit->record('employee.deleted', $employee, $employee->only(['name', 'email', 'role', 'team_id']));
                DB::table('sessions')->where('user_id', $employee->id)->delete();
                $employee->delete();
            });
        } catch (\Illuminate\Database\QueryException $exception) {
            if (! in_array((int) ($exception->errorInfo[1] ?? 0), [19, 1451], true)) {
                throw $exception;
            }
            throw \Illuminate\Validation\ValidationException::withMessages(['employee' => 'This employee has CRM history and cannot be deleted. Disable their account instead.']);
        }

        return $request->is('api/*') ? response()->json(['saved' => true]) : redirect()->route('employees.index')->with('notice', 'Employee deleted.');
    }

    public function index()
    {
        Gate::authorize('manage-staff');

        return view('company.employees', ['employees' => User::staffVisibleTo(auth()->user())->when(request()->filled('employee_id'), fn ($query) => $query->whereKey(request('employee_id')))->with('team')->orderBy('name')->paginate(25), 'teams' => Team::visibleTo(auth()->user())->where('is_active', true)->get(), 'branches' => Branch::where('is_active', true)->when(! auth()->user()->isAdmin(), fn ($q) => $q->whereIn('id', auth()->user()->branchIds()))->get(), 'roles' => auth()->user()->isAdmin() ? config('roles') : array_intersect_key(config('roles'), array_flip(['sales_executive', 'team_leader']))]);
    }

    public function store(Request $request, AuditService $audit)
    {
        Gate::authorize('manage-staff');
        $data = $request->validate($this->rules());
        abort_if($data['role'] === 'super_admin' && $request->user()->role !== 'super_admin', 403);
        DB::transaction(function () use ($data, $audit) {
            $user = User::create($data + ['is_active' => true]);
            if (auth()->user()->isAdmin() && $user->role === 'sales_manager') {
                foreach ($data['managed_branch_ids'] ?? [] as $branch) {
                    DB::table('branch_user')->insertOrIgnore(['user_id' => $user->id, 'branch_id' => $branch]);
                }
            }
            $audit->record('employee.created', $user, $user->only(['name', 'email', 'role', 'branch_id', 'team_id']));
        });

        return $request->is('api/*') ? response()->json(['saved' => true], 201) : back()->with('notice', 'Employee created. Share their initial password securely.');
    }

    public function update(Request $request, User $employee, AuditService $audit)
    {
        Gate::authorize('manage-staff');
        User::staffVisibleTo($request->user())->findOrFail($employee->id);
        abort_if($employee->id === $request->user()->id, 422, 'Use your profile for personal changes.');
        abort_if($employee->role === 'super_admin' && $request->user()->role !== 'super_admin', 403);
        $data = $request->validate($this->rules($employee));
        if (empty($data['password'])) {
            unset($data['password']);
        }
        abort_if($data['role'] === 'super_admin' && $request->user()->role !== 'super_admin', 403);
        DB::transaction(function () use ($data, $employee, $audit) {
            $before = $employee->only(array_diff(array_keys($data), ['password']));
            $employee->update($data);
            if (isset($data['password']) || ! $employee->is_active) {
                $employee->forceFill(['remember_token' => null])->save();
                DB::table('sessions')->where('user_id', $employee->id)->delete();
            }
            if (auth()->user()->isAdmin() && array_key_exists('managed_branch_ids', $data)) {
                DB::table('branch_user')->where('user_id', $employee->id)->delete();
                if ($employee->role === 'sales_manager') {
                    foreach ($data['managed_branch_ids'] ?? [] as $branch) {
                        DB::table('branch_user')->insert(['user_id' => $employee->id, 'branch_id' => $branch]);
                    }
                }
            }
            $audit->record('employee.updated', $employee, ['before' => $before, 'after' => array_diff_key($data, ['password' => true]), 'password_changed' => isset($data['password'])]);
        });

        return $request->is('api/*') ? response()->json(['saved' => true]) : back()->with('notice', 'Employee updated.');
    }

    private function rules(?User $user = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:254', Rule::unique('users')->ignore($user)],
            'role' => ['required', Rule::in(auth()->user()->isAdmin() ? array_keys(config('roles')) : ['sales_executive', 'team_leader'])],
            'team_id' => [auth()->user()->isAdmin() ? 'nullable' : 'required', Rule::exists('teams', 'id')->where('is_active', true)->when(! auth()->user()->isAdmin(), fn ($rule) => $rule->whereIn('branch_id', auth()->user()->branchIds()))],
            'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('is_active', true)->when(! auth()->user()->isAdmin(), fn ($rule) => $rule->whereIn('id', auth()->user()->branchIds()))],
            'managed_branch_ids' => auth()->user()->isAdmin() ? ['nullable', 'array'] : ['prohibited'],
            'managed_branch_ids.*' => ['integer', 'distinct', Rule::exists('branches', 'id')->where('is_active', true)],
            'assignment_capacity' => ['required', 'integer', 'min:0', 'max:10000'],
            'is_available' => ['required', 'boolean'],
        ];
        if ($user) {
            $rules['is_active'] = ['required', 'boolean'];
            $rules['password'] = ['nullable', 'string', 'min:8', 'confirmed'];
        } else {
            $rules['password'] = ['required', 'string', 'min:8', 'confirmed'];
        }

        return $rules;
    }
}
