<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permission = DB::table('permissions')->insertGetId(['name' => 'lead.assign']);
        foreach (DB::table('roles')->whereIn('name', ['super_admin', 'admin', 'sales_manager', 'team_leader'])->pluck('id') as $role) {
            DB::table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'lead.assign')->delete();
    }
};
