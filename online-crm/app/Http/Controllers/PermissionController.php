<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PermissionController extends Controller
{
    public function index()
    {
        Gate::authorize('manage-permissions');

        return view('company.permissions', ['roles' => DB::table('roles')->where('name', '!=', 'super_admin')->get(), 'permissions' => DB::table('permissions')->get(), 'grants' => DB::table('role_permissions')->get()->groupBy('role_id')]);
    }

    public function update(Request $request, int $role)
    {
        Gate::authorize('manage-permissions');
        $record = DB::table('roles')->where('name', '!=', 'super_admin')->find($role);
        abort_unless($record, 404);
        $data = $request->validate(['permission_ids' => ['nullable', 'array'], 'permission_ids.*' => ['integer', 'distinct', 'exists:permissions,id']]);
        DB::transaction(function () use ($role, $data, $record) {
            $before = DB::table('role_permissions')->where('role_id', $role)->pluck('permission_id')->all();
            DB::table('role_permissions')->where('role_id', $role)->delete();
            foreach ($data['permission_ids'] ?? [] as $permission) {
                DB::table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission]);
            }
            DB::table('audit_logs')->insert(['user_id' => auth()->id(), 'action' => 'permissions.updated', 'subject_type' => 'role', 'subject_id' => $role, 'changes' => json_encode(['role' => $record->name, 'before' => $before, 'after' => $data['permission_ids'] ?? []]), 'created_at' => now()]);
        });

        return back()->with('notice', 'Role permissions updated. Record visibility still follows branch/team/ownership rules.');
    }
}
