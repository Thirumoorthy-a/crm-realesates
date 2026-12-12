<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use App\Services\AnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class AnalyticsAndManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_analytics_marketing_and_excel_exports_are_authorized(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create();
        Lead::create(['name' => 'Export me', 'source' => 'WhatsApp', 'campaign' => 'Launch', 'inquiry' => '', 'assigned_user_id' => $owner->id]);
        Lead::create(['name' => 'Private export', 'source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $admin->id]);
        $filters = ['from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString()];
        $report = app(AnalyticsService::class)->report($owner, $filters);
        $this->assertSame(1, $report['metrics']['Leads created in range']);
        $this->actingAs($owner)->get('/analytics')->assertOk();
        $this->get('/marketing')->assertForbidden();
        $xlsx = $this->get('/reports/excel')->assertOk();
        $path = $xlsx->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertNotFalse(simplexml_load_string($sheet));
        $this->assertStringContainsString('Export me', $sheet);
        $this->assertStringNotContainsString('Private export', $sheet);
        $this->assertStringNotContainsString('<f>', $sheet);
        $zip->close();
        unlink($path);
        $this->actingAs($admin)->post('/marketing/campaigns', ['name' => 'Launch', 'source' => 'WhatsApp'])->assertRedirect();
        $campaign = DB::table('campaigns')->first();
        $this->post('/marketing/spend', ['campaign_id' => $campaign->id, 'spent_on' => today()->toDateString(), 'amount' => '100.10', 'reference' => 'SPEND-1'])->assertRedirect();
        $this->post('/marketing/ad-mappings', ['campaign_id' => $campaign->id, 'ad_id' => 'ad42'])->assertRedirect();
        $rows = app(AnalyticsService::class)->marketing($filters['from'], $filters['to']);
        $this->assertSame('100.10', $rows[0]['cpl']);
        $this->assertNull($rows[0]['cpb']);
        $this->get('/marketing')->assertOk()->assertSee('ad42');
    }

    public function test_bulk_transfer_rolls_back_entire_batch_when_capacity_is_insufficient(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $team = Team::create(['name' => 'Bulk team']);
        $target = User::factory()->create(['team_id' => $team->id, 'assignment_capacity' => 1]);
        $one = Lead::create(['source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $admin->id]);
        $two = Lead::create(['source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $admin->id]);
        $data = ['lead_ids' => $one->id.', '.$two->id, 'assigned_user_id' => $target->id, 'reason' => 'Transfer batch', 'idempotency_key' => (string) Str::uuid()];
        $this->actingAs($admin)->post('/bulk-assignment', $data)->assertSessionHasErrors('assigned_user_id');
        $this->assertSame($admin->id, $one->fresh()->assigned_user_id);
        $this->assertDatabaseCount('lead_assignments', 0);
        $target->update(['assignment_capacity' => 2]);
        $this->post('/bulk-assignment', $data)->assertRedirect();
        $this->post('/bulk-assignment', $data)->assertRedirect();
        $this->assertDatabaseCount('lead_assignments', 2);
        $this->get('/calendar')->assertOk();
    }

    public function test_manager_can_manage_only_assigned_branch_staff_without_role_escalation(): void
    {
        $branch = Branch::create(['name' => 'Assigned', 'code' => 'A']);
        $outside = Branch::create(['name' => 'Outside', 'code' => 'B']);
        $team = Team::create(['name' => 'Assigned team', 'branch_id' => $branch->id]);
        $other = Team::create(['name' => 'Outside team', 'branch_id' => $outside->id]);
        $manager = User::factory()->create(['role' => 'sales_manager', 'branch_id' => $branch->id]);
        $member = User::factory()->create(['name' => 'Allowed employee', 'role' => 'sales_executive', 'team_id' => $team->id]);
        $private = User::factory()->create(['name' => 'Private employee', 'role' => 'sales_executive', 'team_id' => $other->id]);
        $this->actingAs($manager)->get('/employees')->assertOk()->assertSee('Allowed employee')->assertDontSee('Private employee');
        $this->get('/teams')->assertOk()->assertSee('Assigned team')->assertDontSee('Outside team');
        $data = ['name' => 'Changed employee', 'email' => $member->email, 'role' => 'sales_executive', 'team_id' => $team->id, 'branch_id' => $branch->id, 'assignment_capacity' => 20, 'is_available' => true, 'is_active' => true];
        $this->put('/employees/'.$member->id, $data)->assertRedirect();
        $data['role'] = 'admin';
        $this->put('/employees/'.$member->id, $data)->assertSessionHasErrors('role');
        $this->put('/employees/'.$private->id, $data)->assertNotFound();
        $this->put('/teams/'.$other->id, ['name' => 'Hacked', 'is_active' => true, 'branch_id' => $branch->id])->assertNotFound();
    }
}
