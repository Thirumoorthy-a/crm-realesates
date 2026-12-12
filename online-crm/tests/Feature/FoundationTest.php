<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_settings_and_branch_updates_are_authorized_and_audited(): void
    {
        $member = User::factory()->create(['role' => 'sales_executive']);
        $this->actingAs($member)->put('/company', ['name' => 'Denied'])->assertForbidden();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($admin)->put('/company', ['name' => 'Company', 'timezone' => 'Asia/Kolkata', 'currency' => 'INR', 'followup_hours' => 24])->assertRedirect();
        $this->post('/branches', ['name' => 'Chennai', 'code' => 'CHE'])->assertRedirect();
        $branch = Branch::firstOrFail();
        $this->put('/branches/'.$branch->id, ['name' => 'Chennai HQ', 'code' => 'CHE', 'is_active' => false])->assertRedirect();
        $this->assertDatabaseHas('branches', ['name' => 'Chennai HQ', 'is_active' => false]);
        $this->assertDatabaseCount('audit_logs', 3);
        $this->get('/company')->assertOk()->assertDontSee('Add branch')->assertSee('Manage teams and members');
        $this->get('/audit')->assertOk()->assertSee('company.updated');
    }

    public function test_project_mapping_scopes_reads_and_prevents_unauthorized_writes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $team = Team::create(['name' => 'Sales']);
        $this->actingAs($admin)->post('/projects', ['name' => 'Visible project', 'code' => 'V1', 'type' => 'Plots', 'is_active' => true, 'team_ids' => [$team->id], 'price_per_sqft' => '1234.50'])->assertRedirect('/projects');
        $project = Project::firstOrFail();
        Project::create(['name' => 'Secret project', 'code' => 'S1', 'type' => 'Plots']);
        $this->assertSame('1234.50', $project->price_per_sqft);
        $this->get('/projects/'.$project->id.'/edit')->assertOk();
        $member = User::factory()->create(['team_id' => $team->id]);
        $this->actingAs($member)->get('/projects')->assertOk()->assertSee('Visible project')->assertDontSee('Secret project');
        $this->put('/projects/'.$project->id, [])->assertForbidden();
        $this->get('/audit')->assertForbidden();
        $this->get('/company')->assertForbidden();
    }

    public function test_dashboard_does_not_expose_other_executives_leads(): void
    {
        $member = User::factory()->create();
        Lead::create(['name' => 'Private customer', 'source' => 'Website', 'inquiry' => '', 'assigned_user_id' => User::factory()->create()->id]);
        $this->actingAs($member)->get('/dashboard')->assertOk()->assertDontSee('Private customer');
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/dashboard')->assertOk()->assertSee('Private customer');
    }
}
