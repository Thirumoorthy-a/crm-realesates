<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Services\MobileNumber;
use Database\Seeders\SampleDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReferenceAndScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_reference_data_and_sample_seeder_are_idempotent(): void
    {
        $this->assertDatabaseCount('roles', 6);
        $this->assertDatabaseCount('lead_sources', 13);
        $this->seed(SampleDataSeeder::class);
        $this->seed(SampleDataSeeder::class);
        $this->assertDatabaseCount('leads', 3);
        $this->assertDatabaseCount('customers', 3);
        $this->assertDatabaseCount('followup_tasks', 3);
        $this->assertDatabaseCount('site_visits', 1);
        $this->assertDatabaseCount('plots', 1);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_mobile_normalization_supports_indian_variants_and_international_numbers(): void
    {
        foreach (['98765 43210', '09876543210', '+91 98765 43210', '00919876543210'] as $phone) {
            $this->assertSame('919876543210', MobileNumber::normalize($phone));
        }
        $this->assertSame('442079460000', MobileNumber::normalize('+44 20 7946 0000'));
        $this->assertNull(MobileNumber::normalize('123'));
    }

    public function test_permissions_are_enforced_for_reports_and_receptionists(): void
    {
        $user = User::factory()->create(['role' => 'sales_executive']);
        Lead::create(['name' => 'Export allowed', 'source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $user->id]);
        Lead::create(['name' => 'Export private', 'source' => 'Website', 'inquiry' => '', 'assigned_user_id' => User::factory()->create()->id]);
        $response = $this->actingAs($user)->get('/reports/export');
        $response->assertOk();
        $this->assertStringContainsString('Export allowed', $response->streamedContent());
        $this->assertStringNotContainsString('Export private', $response->streamedContent());
        $role = DB::table('roles')->where('name', 'sales_executive')->value('id');
        $permission = DB::table('permissions')->where('name', 'report.view')->value('id');
        DB::table('role_permissions')->where('role_id', $role)->where('permission_id', $permission)->delete();
        $this->get('/reports/export')->assertForbidden();
        $receptionist = User::factory()->create(['role' => 'receptionist']);
        $this->actingAs($receptionist)->get('/reports')->assertForbidden();
        $this->post('/leads', ['source' => 'Website'])->assertForbidden();
        $this->post('/imports', [])->assertForbidden();
    }
}
