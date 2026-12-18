<?php

namespace Tests\Feature;

use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\Lead;
use App\Models\MobileAccessToken;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_admin_can_create_employee_and_assign_whatsapp_lead_with_app_json(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->loginAsRole('admin');
        $team = Team::create(['name' => 'App JSON team']);
        $payload = ['name' => 'App employee', 'email' => 'app-json@example.test', 'role' => 'sales_executive', 'team_id' => $team->id, 'branch_id' => null, 'managed_branch_ids' => [], 'password' => 'Fixture-password-123', 'password_confirmation' => 'Fixture-password-123', 'assignment_capacity' => 100, 'is_available' => true];
        $this->withHeader('Idempotency-Key', 'fixture-app-admin-create-001')->postJson('/api/mobile/v1/admin/employees', $payload)->assertCreated();
        $employee = User::where('email', $payload['email'])->firstOrFail();
        $this->assertSame($team->id, $employee->team_id);
        $lead = Lead::create(['name' => 'WhatsApp app buyer', 'phone' => '9876509876', 'source' => 'WhatsApp', 'inquiry' => 'Plot', 'campaign' => 'Green City']);
        $this->withHeader('Idempotency-Key', 'fixture-app-admin-assign-001')->postJson('/api/mobile/v1/leads/'.$lead->id.'/quick-assign', ['assigned_user_id' => $employee->id, 'idempotency_key' => 'fixture-app-admin-assign-001'])->assertOk();
        $this->assertSame($employee->id, $lead->fresh()->assigned_user_id);
    }

    public function test_assignment_needs_no_reason_and_lists_managers_with_availability(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $admin = $this->loginAsRole('admin');
        $team = Team::create(['name' => 'Manager sales team']);
        $manager = User::factory()->create(['role' => 'sales_manager', 'team_id' => $team->id]);
        $unavailable = User::factory()->create(['role' => 'sales_manager', 'team_id' => null]);
        $this->getJson('/api/mobile/v1/assignees')->assertOk()
            ->assertJsonFragment(['id' => $manager->id, 'name' => $manager->name, 'role' => 'sales_manager', 'label' => $manager->name.' - Sales Manager', 'eligible' => true])
            ->assertJsonFragment(['id' => $unavailable->id, 'eligible' => false])
            ->assertJsonMissing(['id' => $admin->id, 'role' => 'admin']);
        $lead = Lead::create(['name' => 'No reason buyer', 'phone' => '9876512345', 'source' => 'WhatsApp', 'inquiry' => '', 'campaign' => '']);
        $this->postJson('/api/mobile/v1/leads/'.$lead->id.'/assign', ['assigned_user_id' => $manager->id, 'idempotency_key' => 'fixture-reasonless-assignment'])->assertOk();
        $this->assertSame($manager->id, $lead->fresh()->assigned_user_id);
        $this->assertDatabaseHas('lead_assignments', ['lead_id' => $lead->id, 'reason' => 'Manual assignment']);
    }

    private function loginAsRole(string $role = 'super_admin'): User
    {
        $user = User::factory()->create(['role' => $role]);
        $plain = 'mobile-admin-fixture-'.$user->id;
        MobileAccessToken::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $plain), 'password_stamp' => hash('sha256', $user->password), 'device_name' => 'Fixture', 'expires_at' => now()->addDay()]);
        $this->withToken($plain);
        return $user;
    }

    public function test_employee_cannot_access_or_mutate_admin_resources(): void
    {
        $this->loginAsRole('sales_executive');
        $target = User::factory()->create();
        $team = Team::create(['name' => 'Protected team']);
        foreach (['directory', 'integrations'] as $resource) $this->getJson('/api/mobile/v1/admin/'.$resource)->assertForbidden();
        $this->postJson('/api/mobile/v1/admin/employees', [])->assertForbidden();
        $this->patchJson('/api/mobile/v1/admin/employees/'.$target->id, [])->assertForbidden();
        $this->deleteJson('/api/mobile/v1/admin/employees/'.$target->id, ['confirmed' => true])->assertForbidden();
        $this->postJson('/api/mobile/v1/admin/teams', [])->assertForbidden();
        $this->patchJson('/api/mobile/v1/admin/teams/'.$team->id, [])->assertForbidden();
    }

    public function test_admin_can_manage_teams_and_employee_lifecycle_with_existing_guards(): void
    {
        $admin = $this->loginAsRole();
        $this->postJson('/api/mobile/v1/admin/teams', ['name' => 'Mobile team'])->assertCreated();
        $team = Team::where('name', 'Mobile team')->firstOrFail();
        $body = ['name' => 'Mobile employee', 'email' => 'admin-crud@example.test', 'role' => 'sales_executive', 'team_id' => $team->id, 'password' => 'Fixture-password-123', 'password_confirmation' => 'Fixture-password-123', 'assignment_capacity' => 100, 'is_available' => true];
        $this->postJson('/api/mobile/v1/admin/employees', $body)->assertCreated();
        $employee = User::where('email', $body['email'])->firstOrFail();
        $this->getJson('/api/mobile/v1/admin/directory')->assertOk()->assertJsonFragment(['email' => $body['email']])->assertJsonMissingPath('employees.0.password');
        $this->patchJson('/api/mobile/v1/admin/employees/'.$employee->id, array_merge($body, ['name' => 'Renamed employee', 'is_active' => false]))->assertOk();
        $this->assertFalse($employee->fresh()->is_active);
        $this->patchJson('/api/mobile/v1/admin/teams/'.$team->id, ['name' => 'Renamed team', 'is_active' => false])->assertOk();
        $this->assertFalse($team->fresh()->is_active);
        $this->deleteJson('/api/mobile/v1/admin/employees/'.$admin->id, ['confirmed' => true])->assertForbidden();
        $this->deleteJson('/api/mobile/v1/admin/employees/'.$employee->id, [])->assertUnprocessable();
        $this->deleteJson('/api/mobile/v1/admin/employees/'.$employee->id, ['confirmed' => true])->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $employee->id]);
    }

    public function test_linked_employee_is_preserved_and_regular_admin_cannot_escalate_super_admin(): void
    {
        $this->loginAsRole('admin');
        $employee = User::factory()->create(['team_id' => Team::create(['name' => 'Linked team'])->id]);
        Lead::create(['name' => 'Protected buyer', 'phone' => '9876543210', 'source' => 'Website', 'inquiry' => '', 'campaign' => '', 'assigned_user_id' => $employee->id, 'team_id' => $employee->team_id]);
        $this->deleteJson('/api/mobile/v1/admin/employees/'.$employee->id, ['confirmed' => true])->assertUnprocessable();
        $body = ['name' => 'Escalation', 'email' => 'escalation@example.test', 'role' => 'super_admin', 'password' => 'Fixture-password-123', 'password_confirmation' => 'Fixture-password-123', 'assignment_capacity' => 0, 'is_available' => false];
        $this->postJson('/api/mobile/v1/admin/employees', $body)->assertForbidden();
        $super = User::factory()->create(['role' => 'super_admin']);
        $this->deleteJson('/api/mobile/v1/admin/employees/'.$super->id, ['confirmed' => true])->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $employee->id]);
    }

    public function test_integration_health_never_returns_credentials_payload_or_raw_error(): void
    {
        $this->loginAsRole();
        $account = IntegrationAccount::create(['name' => 'Private connection', 'provider' => 'meta', 'credentials' => ['app_secret' => 'fixture-private-value'], 'settings' => ['private' => 'fixture-private-value'], 'is_active' => true]);
        IntegrationEvent::create(['integration_account_id' => $account->id, 'external_id' => 'private-reference', 'payload' => ['phone' => 'fixture-private-value'], 'error' => 'fixture-private-value', 'status' => 'FAILED']);
        $r = $this->getJson('/api/mobile/v1/admin/integrations')->assertOk()->assertJsonPath('events.0.status', 'FAILED');
        $this->assertStringNotContainsString('fixture-private-value', $r->getContent());
        $r->assertJsonMissingPath('accounts.0.credentials')->assertJsonMissingPath('events.0.payload');
    }
}
