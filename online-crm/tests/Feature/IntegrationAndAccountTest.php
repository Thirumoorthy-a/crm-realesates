<?php

namespace Tests\Feature;

use App\Jobs\ProcessIntegrationEvent;
use App\Models\FollowupTask;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class IntegrationAndAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_website_endpoint_authentication_validation_and_duplicate_processing(): void
    {
        $user = User::factory()->create(['team_id' => Team::create(['name' => 'Web team'])->id]);
        $account = IntegrationAccount::create(['name' => 'Test website', 'provider' => 'website', 'credentials' => ['token_hash' => hash('sha256', 'test-token')], 'is_active' => true, 'assigned_user_id' => $user->id]);
        $url = '/webhooks/website/'.$account->id;
        $payload = ['external_id' => 'E1', 'name' => 'Website customer', 'phone' => '+91 98765 43210', 'utm_campaign' => 'Launch'];
        $this->postJson($url, $payload)->assertUnauthorized();
        $this->withToken('test-token')->postJson($url, [])->assertUnprocessable();
        Bus::fake([ProcessIntegrationEvent::class]);
        $this->postJson($url, $payload)->assertAccepted();
        $this->postJson($url, $payload)->assertAccepted();
        $this->assertDatabaseCount('integration_events', 1);
        Bus::assertDispatchedTimes(ProcessIntegrationEvent::class, 1);
        $event = IntegrationEvent::firstOrFail();
        $this->assertStringNotContainsString('Website customer', DB::table('integration_events')->value('payload'));
        $job = new ProcessIntegrationEvent($event->id);
        $job->handle();
        $job->handle();
        $this->assertDatabaseCount('leads', 1);
        $this->assertDatabaseCount('lead_enquiries', 1);
        $this->assertSame('PROCESSED', $event->fresh()->status);
        $this->assertSame('Launch', Lead::first()->campaign);
    }

    public function test_followup_reminders_are_not_duplicated(): void
    {
        $user = User::factory()->create();
        $lead = Lead::create(['name' => 'Due lead', 'source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $user->id]);
        FollowupTask::create(['lead_id' => $lead->id, 'assigned_user_id' => $user->id, 'due_at' => now()->subHour(), 'type' => 'Call']);
        $this->artisan('crm:remind-followups')->assertSuccessful();
        $this->artisan('crm:remind-followups')->assertSuccessful();
        $this->assertSame(1, $user->notifications()->count());
        $this->actingAs($user)->get('/notifications')->assertOk()->assertSee('Follow-up due');
        $other = User::factory()->create();
        $this->actingAs($other)->post('/notifications/'.$user->notifications()->first()->id.'/read')->assertNotFound();
    }

    public function test_secure_reset_requires_valid_token_and_profile_cannot_change_role(): void
    {
        $user = User::factory()->create();
        $this->get('/forgot-password')->assertOk();
        $this->post('/reset-password', ['email' => $user->email, 'token' => 'invalid', 'password' => 'NewSecurePassword123!', 'password_confirmation' => 'NewSecurePassword123!'])->assertSessionHasErrors('email');
        $token = Password::createToken($user);
        $this->get('/reset-password/'.$token.'?email='.urlencode($user->email))->assertOk();
        $this->post('/reset-password', ['email' => $user->email, 'token' => $token, 'password' => 'NewSecurePassword123!', 'password_confirmation' => 'NewSecurePassword123!'])->assertRedirect('/login');
        $this->assertTrue(Hash::check('NewSecurePassword123!', $user->fresh()->password));
        $this->actingAs($user)->put('/profile', ['name' => 'Updated', 'role' => 'super_admin'])->assertRedirect();
        $this->assertSame('Updated', $user->fresh()->name);
        $this->assertNotSame('super_admin', $user->fresh()->role);
    }
}
