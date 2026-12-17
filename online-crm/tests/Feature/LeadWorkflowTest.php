<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_lead_page_handles_members_without_teams_and_only_offers_active_teams(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['name' => 'No Team Person', 'role' => 'team_leader', 'team_id' => null]);
        $inactive = Team::create(['name' => 'Inactive Sales', 'is_active' => false]);
        User::factory()->create(['name' => 'Inactive Team Person', 'team_id' => $inactive->id]);
        $active = Team::create(['name' => 'Active Sales', 'is_active' => true]);
        User::factory()->create(['name' => 'Eligible Person', 'team_id' => $active->id]);

        $this->actingAs($admin)->get('/leads')->assertOk()
            ->assertSee('Active Sales - Eligible Person')
            ->assertDontSee('Inactive Sales - Inactive Team Person');
        $this->post('/leads', ['name' => 'Enquiry', 'phone' => '9876501234', 'source' => 'Facebook Ads',
            'assignee_id' => User::where('name', 'No Team Person')->firstOrFail()->id])
            ->assertSessionHasErrors('assignee_id');
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_guests_are_redirected_to_sign_in(): void
    {
        $this->get('/leads')->assertRedirect(route('login'));
    }

    public function test_inactive_accounts_cannot_sign_in_or_manage_teams(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        $this->post(route('login.store'), [
            'email' => $inactive->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $member = User::factory()->create();
        $this->actingAs($member)->get(route('teams.index'))->assertForbidden();
    }

    public function test_admin_can_create_team_member_and_assign_a_lead(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $this->post(route('teams.store'), ['name' => 'North Sales'])
            ->assertRedirect();
        $team = Team::where('name', 'North Sales')->firstOrFail();
        $this->post(route('teams.members.store'), [
            'name' => 'Sales One',
            'email' => 'sales-one@example.test',
            'password' => 'a-unique-password-123',
            'password_confirmation' => 'a-unique-password-123',
            'team_id' => $team->id,
        ])->assertRedirect();
        $member = User::where('email', 'sales-one@example.test')->firstOrFail();

        $this->post(route('leads.store'), [
            'name' => 'Property enquiry',
            'phone' => '+91 98765 43210',
            'source' => 'Facebook Ads',
            'assignee_id' => $member->id,
        ])->assertRedirect(route('leads.index'));

        $this->assertDatabaseHas('leads', [
            'name' => 'Property enquiry',
            'phone_normalized' => '919876543210',
            'team_id' => $team->id,
            'assigned_user_id' => $member->id,
            'created_by' => $admin->id,
        ]);
    }

    public function test_member_only_sees_and_updates_own_leads_and_report(): void
    {
        $team = Team::create(['name' => 'South Sales']);
        $member = User::factory()->create(['role' => 'member', 'team_id' => $team->id]);
        $otherMember = User::factory()->create(['role' => 'member', 'team_id' => $team->id]);
        $ownLead = $this->makeLead($member, 'Own lead', '+91 90000 00001');
        $otherLead = $this->makeLead($otherMember, 'Private lead', '+91 90000 00002');

        $this->actingAs($member);
        $this->get(route('leads.index'))
            ->assertOk()
            ->assertSee('Own lead')
            ->assertDontSee('Private lead');
        $this->get(route('reports.index'))
            ->assertOk()
            ->assertSee('1');
        $export = $this->get(route('reports.export'))->assertOk();
        $this->assertStringContainsString('Own lead', $export->streamedContent());
        $this->assertStringNotContainsString('Private lead', $export->streamedContent());
        $this->patch(route('leads.status', $otherLead), ['status' => 'Won'])->assertForbidden();
        $this->patch(route('leads.status', $ownLead), ['status' => 'Contacted'])->assertRedirect();
        $this->assertDatabaseHas('leads', ['id' => $ownLead->id, 'status' => 'Contacted']);
        $this->assertDatabaseHas('leads', ['id' => $otherLead->id, 'status' => 'New']);
    }

    public function test_lead_filters_keep_scope_and_status_errors_are_returned_for_inline_editing(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $other = User::factory()->create(['role' => 'member']);
        $own = $this->makeLead($member, 'Visible enquiry', '9000000001');
        $this->makeLead($other, 'Private enquiry', '9000000002');

        $this->actingAs($member)->get(route('leads.index', ['from' => today()->toDateString(), 'per_page' => 10]))
            ->assertOk()->assertSee('Visible enquiry')->assertDontSee('Private enquiry');
        $this->get(route('leads.index', ['from' => today()->addDay()->toDateString()]))
            ->assertOk()->assertDontSee('Visible enquiry');
        $this->patchJson(route('leads.status', $own), ['status' => 'Lost'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame('New', $own->fresh()->status);
    }

    private function makeLead(User $assignee, string $name, string $phone): Lead
    {
        return Lead::create([
            'name' => $name,
            'phone' => $phone,
            'phone_normalized' => preg_replace('/\D+/', '', $phone),
            'email' => '',
            'source' => 'Website',
            'campaign' => '',
            'inquiry' => '',
            'status' => 'New',
            'team_id' => $assignee->team_id,
            'assigned_user_id' => $assignee->id,
        ]);
    }
}
