<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_user', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['branch_id', 'user_id']);
        });
        $staff = DB::table('permissions')->insertGetId(['name' => 'staff.manage']);
        foreach (DB::table('roles')->whereIn('name', ['super_admin', 'admin', 'sales_manager'])->pluck('id') as $role) {
            DB::table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $staff]);
        }
        DB::table('role_permissions')->insertOrIgnore(['role_id' => DB::table('roles')->where('name', 'sales_manager')->value('id'), 'permission_id' => DB::table('permissions')->where('name', 'team.manage')->value('id')]);
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'staff.manage')->delete();
        Schema::dropIfExists('branch_user');
    }
};
