<?php

namespace Tests\Feature;

use App\Models\IntegrationAccount;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use App\Services\LeadEmailParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetaAndEmailCaptureTest extends TestCase
{
    use RefreshDatabase;

    public function test_mailbox_requires_an_active_team_and_returns_a_form_error(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $executive = User::factory()->create();
        $data = ['name' => 'Portal inbox', 'host' => 'imap.gmail.com', 'port' => 993,
            'username' => 'fixture@example.com', 'password' => 'fixture-app-password',
            'assigned_user_id' => $executive->id];

        foreach ([null, Team::create(['name' => 'Inactive', 'is_active' => false])->id] as $teamId) {
            $executive->update(['team_id' => $teamId]);
            $this->actingAs($admin)->from('/integrations')->post('/integrations/email', $data)
                ->assertRedirect('/integrations')->assertSessionHasErrors('assigned_user_id')
                ->assertSessionMissing('_old_input.password');
            $this->assertDatabaseCount('integration_accounts', 0);
        }

        $team = Team::create(['name' => 'Active', 'is_active' => true]);
        $executive->update(['team_id' => $team->id]);
        $this->post('/integrations/email', $data)->assertRedirect('/integrations')->assertSessionHasNoErrors();
        $account = IntegrationAccount::firstOrFail();
        $this->assertSame($executive->id, $account->assigned_user_id);
        $this->assertSame('AWAITING_MAIL', $account->status);
        $this->assertSame($data['password'], $account->credentials['password']);
    }

    public function test_integration_page_only_offers_executives_with_active_teams(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $team = Team::create(['name' => 'Active', 'is_active' => true]);
        $eligible = User::factory()->create(['team_id' => $team->id]);
        User::factory()->create();
        User::factory()->create(['team_id' => $team->id, 'is_active' => false]);
        $this->actingAs($admin)->get('/integrations')->assertOk()
            ->assertViewHas('executives', fn ($users) => $users->modelKeys() === [$eligible->id]);
    }

    private function metaAccount(): IntegrationAccount
    {
        $team = Team::create(['name' => 'Meta team']);
        $user = User::factory()->create(['team_id' => $team->id]);

        return IntegrationAccount::create(['name' => 'Meta', 'provider' => 'meta', 'is_active' => true, 'assigned_user_id' => $user->id, 'settings' => ['page_id' => '1234567890'], 'credentials' => ['app_secret' => 'fixture-app-secret-1234', 'verify_token' => 'fixture-verify-token-1', 'page_access_token' => 'fixture-page-token-123456']]);
    }

    private function signedPost(IntegrationAccount $account, array $body, ?string $secret = null)
    {
        $json = json_encode($body);

        return $this->call('POST', '/webhooks/meta/'.$account->id, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $json, $secret ?? 'fixture-app-secret-1234')], $json);
    }

    public function test_meta_verification_requires_the_token(): void
    {
        $account = $this->metaAccount();
        $this->get('/webhooks/meta/'.$account->id.'?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=42')->assertForbidden();
        $this->get('/webhooks/meta/'.$account->id.'?hub_mode=subscribe&hub_verify_token=fixture-verify-token-1&hub_challenge=42')->assertOk()->assertSee('42');
    }

    public function test_meta_rejects_bad_signature_and_creates_an_instagram_lead_once(): void
    {
        Http::fake(['graph.facebook.com/v21.0/1234567890*' => Http::response(['name' => 'Murugan Page']), 'graph.facebook.com/v21.0/9*' => Http::response(['name' => 'Gold Offer']), 'graph.facebook.com/*' => Http::response(['platform' => 'ig', 'campaign_name' => 'Plots', 'field_data' => [['name' => 'full_name', 'values' => ['Meta Buyer']], ['name' => 'phone_number', 'values' => ['+919876501234']], ['name' => 'city', 'values' => ['Coimbatore']]]])]);
        $account = $this->metaAccount();
        $body = ['entry' => [['id' => '1234567890', 'changes' => [['field' => 'leadgen', 'value' => ['leadgen_id' => '555000111', 'page_id' => '1234567890', 'form_id' => '9']]]]]];

        $this->signedPost($account, $body, 'wrong-secret')->assertUnauthorized();
        $this->assertSame(0, Lead::count());

        $this->signedPost($account, $body)->assertOk();
        $this->signedPost($account, $body)->assertOk();
        $lead = Lead::firstOrFail();
        $this->assertSame(1, Lead::count());
        $this->assertSame('Instagram', $lead->source);
        $this->assertSame('Meta Buyer', $lead->name);
        $this->assertSame('Plots', $lead->campaign);
        $this->assertSame('Murugan Page', $lead->latestMetaEnquiry->metadata['meta_page_name']);
        $this->assertSame('Gold Offer', $lead->latestMetaEnquiry->metadata['meta_form_name']);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/leads')->assertOk()->assertSee('Murugan Page')->assertSee('Gold Offer');
        $this->artisan('crm:refresh-meta-lead-names')->assertSuccessful();
        $this->assertSame(1, Lead::count());
    }

    public function test_one_callback_routes_two_pages_and_rejects_other_app_connections(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $first = $this->metaAccount();
        $second = $first->replicate();
        $second->name = 'Krishna';
        $second->settings = ['page_id' => '1084954731365482'];
        $second->save();
        $other = $first->replicate();
        $other->settings = ['page_id' => '9999999999'];
        $other->credentials = array_replace($first->credentials, ['app_secret' => 'different-app-secret']);
        $other->save();
        $body = ['entry' => []];
        foreach (['1234567890', '1084954731365482', '9999999999'] as $index => $page) {
            $body['entry'][] = ['id' => $page, 'changes' => [['field' => 'leadgen', 'value' => ['page_id' => $page, 'leadgen_id' => (string)(555000111 + $index)]]]];
        }
        $this->signedPost($first, $body)->assertOk();
        $this->signedPost($first, $body)->assertOk();
        $this->assertDatabaseCount('integration_events', 2);
        $this->assertDatabaseHas('integration_events', ['integration_account_id' => $second->id, 'external_id' => '555000112']);
        $this->assertDatabaseMissing('integration_events', ['integration_account_id' => $other->id]);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\ProcessIntegrationEvent::class, 2);
        $second->update(['is_active' => false]);
        $body['entry'][1]['changes'][0]['value']['leadgen_id'] = '555000999';
        $this->signedPost($first, $body)->assertOk();
        $this->assertDatabaseCount('integration_events', 2);
    }

    public function test_portal_email_parsing_and_sender_check(): void
    {
        $parser = new LeadEmailParser;
        $this->assertSame('Magicbricks', $parser->sourceFor('leads@mail.magicbricks.com'));
        $this->assertSame('99acres', $parser->sourceFor('noreply@99acres.com'));
        $this->assertNull($parser->sourceFor('x@magicbricks.com.evil.io'));

        $lead = $parser->parse('New enquiry for your plot', '<p>Name: Ravi Kumar</p><p>Mobile: +91 98765 43210</p><p>Email: ravi@example.com</p>', 'noreply@magicbricks.com');
        $this->assertSame('Ravi Kumar', $lead['name']);
        $this->assertSame('+919876543210', $lead['phone']);
        $this->assertSame('ravi@example.com', $lead['email']);
        $this->assertNull($parser->parse('Newsletter', 'No contact here', 'noreply@99acres.com'));
    }
}
