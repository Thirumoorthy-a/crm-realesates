<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->string('label', 100);
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
        });
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });
        Schema::create('lead_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->boolean('is_active')->default(true);
        });
        $permissions = ['company.manage', 'team.manage', 'lead.create', 'lead.update', 'lead.import', 'report.view'];
        foreach ($permissions as $name) {
            DB::table('permissions')->insert(['name' => $name]);
        }
        foreach (['super_admin' => 'Super Admin', 'admin' => 'Admin', 'sales_manager' => 'Sales Manager', 'team_leader' => 'Team Leader', 'sales_executive' => 'Sales Executive', 'receptionist' => 'Receptionist'] as $name => $label) {
            $role = DB::table('roles')->insertGetId(compact('name', 'label'));
            $grants = in_array($name, ['super_admin', 'admin']) ? $permissions : ($name === 'receptionist' ? ['lead.create'] : ['lead.create', 'lead.update', 'lead.import', 'report.view']);
            foreach (DB::table('permissions')->whereIn('name', $grants)->pluck('id') as $permission) {
                DB::table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission]);
            }
        }
        foreach (['Facebook Ads', 'Instagram', 'Google Ads', 'Website', 'IndiaMART', 'JustDial', 'Referral', 'Walk-in', 'WhatsApp', 'Other', 'Magicbricks', '99acres', 'Nithrabhoomi'] as $name) {
            DB::table('lead_sources')->insert(['name' => $name]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_sources');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
