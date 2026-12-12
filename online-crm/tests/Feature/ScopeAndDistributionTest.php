<?php

namespace Tests\Feature;

use App\Livewire\LeadSearch;
use App\Models\Branch;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use App\Services\DistributionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ScopeAndDistributionTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_and_branch_managers_have_scoped_visibility_and_search(): void
    {
        $branch = Branch::create(['name' => 'Chennai', 'code' => 'CH']);
        $team = Team::create(['name' => 'Chennai team', 'branch_id' => $branch->id]);
        $other = Team::create(['name' => 'Other']);
        Lead::create(['name' => 'Allowed customer', 'source' => 'Website', 'inquiry' => '', 'team_id' => $team->id]);
        Lead::create(['name' => 'Restricted customer', 'source' => 'Website', 'inquiry' => '', 'team_id' => $other->id]);
        $leader = User::factory()->create(['role' => 'team_leader', 'team_id' => $team->id]);
        $this->actingAs($leader)->get('/leads')->assertSee('Allowed customer')->assertDontSee('Restricted customer');
        Livewire::test(LeadSearch::class)->set('query', 'customer')->assertSee('Allowed customer')->assertDontSee('Restricted customer');
        $manager = User::factory()->create(['role' => 'sales_manager', 'branch_id' => $branch->id]);
        $this->actingAs($manager)->get('/reports')->assertOk();
        $this->get('/reports/export')->assertOk();
        $this->get('/dashboard')->assertSee('Allowed customer')->assertDontSee('Restricted customer');
    }

    public function test_round_robin_rotates_and_skips_unavailable_users(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $team = Team::create(['name' => 'Round robin']);
        $one = User::factory()->create(['team_id' => $team->id]);
        $two = User::factory()->create(['team_id' => $team->id]);
        $unavailable = User::factory()->create(['team_id' => $team->id, 'is_available' => false]);
        $service = app(DistributionService::class);
        foreach ([$one, $two, $one] as $expected) {
            $lead = Lead::create(['source' => 'Website', 'inquiry' => '']);
            $key = (string) Str::uuid();
            $service->distribute($lead, $team, $admin, 'round_robin', $key);
            $service->distribute($lead, $team, $admin, 'round_robin', $key);
            $this->assertSame($expected->id, $lead->fresh()->assigned_user_id);
        }
        $this->assertDatabaseCount('lead_assignments', 3);
        $this->assertSame(0, $unavailable->assignedLeads()->count());
    }
}
