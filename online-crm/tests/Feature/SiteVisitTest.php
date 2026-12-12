<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteVisitTest extends TestCase
{
    use RefreshDatabase;

    public function test_visit_can_be_scheduled_rescheduled_and_completed_once(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $lead = Lead::create(['name' => 'Visitor', 'source' => 'Walk-in', 'inquiry' => '', 'assigned_user_id' => $admin->id]);
        $project = Project::create(['name' => 'Site', 'code' => 'SITE', 'type' => 'Plots']);
        $this->actingAs($admin)->post('/visits', ['lead_id' => $lead->id, 'project_id' => $project->id, 'scheduled_at' => now()->addDay()->toDateTimeString(), 'transport_required' => true])->assertRedirect();
        $visit = SiteVisit::firstOrFail();
        $this->put('/visits/'.$visit->id, ['action' => 'reschedule', 'scheduled_at' => now()->addDays(2)->toDateTimeString()])->assertRedirect();
        $this->put('/visits/'.$visit->id, ['action' => 'complete', 'feedback' => 'Liked the location'])->assertRedirect();
        $this->assertDatabaseHas('site_visits', ['id' => $visit->id, 'status' => 'COMPLETED', 'feedback' => 'Liked the location']);
        $this->put('/visits/'.$visit->id, ['action' => 'cancel'])->assertSessionHasErrors('action');
        $this->get('/visits')->assertOk()->assertSee('Liked the location');
        $this->actingAs(User::factory()->create())->get('/visits')->assertOk()->assertDontSee('Liked the location');
        $this->put('/visits/'.$visit->id, ['action' => 'cancel'])->assertForbidden();
    }

    public function test_employee_role_management_cannot_promote_to_super_admin_or_disable_self(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/employees')->assertOk();
        $data = ['name' => 'New executive', 'email' => 'exec@example.test', 'role' => 'super_admin', 'password' => 'UnsharedPassword123!', 'password_confirmation' => 'UnsharedPassword123!', 'is_available' => true, 'assignment_capacity' => 20];
        $this->post('/employees', $data)->assertForbidden();
        $data['role'] = 'sales_executive';
        $this->post('/employees', $data)->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'exec@example.test', 'role' => 'sales_executive']);
        $this->put('/employees/'.$admin->id, [])->assertUnprocessable();
        $this->actingAs(User::where('email', 'exec@example.test')->first())->get('/employees')->assertForbidden();
    }
}
