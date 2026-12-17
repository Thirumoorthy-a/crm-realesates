<?php

namespace Tests\Feature;

use App\Jobs\ProcessWhatsappEvent;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\WhatsappIngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use App\Jobs\SendMobilePush;
use Tests\TestCase;

class WhatsappTest extends TestCase
{
    use RefreshDatabase;

    public function test_failure_diagnostics_explain_capacity_without_exposing_raw_errors(): void
    {
        $account = $this->account();
        $event = IntegrationEvent::create(['integration_account_id' => $account->id, 'external_id' => 'diagnostic-fixture', 'payload' => []]);
        $job = new ProcessWhatsappEvent($event->id);
        $job->failed(new \RuntimeException('WhatsApp routing capacity reached.'));
        $this->assertStringContainsString('open-lead capacity', $event->fresh()->error);
        $job->failed(new \RuntimeException('private database credentials fixture'));
        $this->assertStringNotContainsString('private database credentials', $event->fresh()->error);
        $this->assertStringContainsString('server log', $event->fresh()->error);
    }

    private function account(): IntegrationAccount
    {
        $team = Team::create(['name' => 'WhatsApp team']);
        $executive = User::factory()->create(['team_id' => $team->id]);

        return IntegrationAccount::create(['provider' => 'whatsapp', 'name' => 'Fixture account', 'is_active' => true, 'assigned_user_id' => $executive->id, 'credentials' => ['app_secret' => 'fixture-secret-not-live', 'verify_token' => 'fixture-verify-token'], 'settings' => ['waba_id' => '111', 'phone_number_id' => '222', 'capture_since' => now()->subMinute()->toIso8601String(), 'capture_organic' => false]]);
    }

    private function payload(string $id = 'wamid.fixture', bool $ad = true, ?int $timestamp = null): array
    {
        $message = ['from' => '919876543210', 'id' => $id, 'timestamp' => (string) ($timestamp ?? now()->timestamp), 'type' => 'text', 'text' => ['body' => 'Interested in a plot']];
        if ($ad) {
            $message['referral'] = ['source_type' => 'ad', 'source_id' => 'ad123', 'source_url' => 'https://fb.me/fixture', 'headline' => 'Garden plots', 'ctwa_clid' => 'fixture-click'];
        }

        return ['object' => 'whatsapp_business_account', 'entry' => [['id' => '111', 'changes' => [['field' => 'messages', 'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '222'], 'contacts' => [['wa_id' => '919876543210', 'profile' => ['name' => 'Ad customer']]], 'messages' => [$message]]]]]]];
    }

    private function deliver(IntegrationAccount $account, array $payload, bool $valid = true)
    {
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = 'sha256='.hash_hmac('sha256', $raw, $valid ? 'fixture-secret-not-live' : 'wrong');

        return $this->call('POST', '/webhooks/whatsapp/'.$account->id, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $signature], $raw);
    }

    public function test_signed_ad_enquiry_creates_one_lead_and_preserves_attribution(): void
    {
        $account = $this->account();
        Bus::fake([ProcessWhatsappEvent::class]);
        $this->deliver($account, $this->payload(), false)->assertUnauthorized();
        $this->deliver($account, $this->payload())->assertOk()->assertJson(['accepted' => 1]);
        $this->deliver($account, $this->payload())->assertOk()->assertJson(['accepted' => 0]);
        Bus::assertDispatchedTimes(ProcessWhatsappEvent::class, 1);
        $event = IntegrationEvent::firstOrFail();
        $service = app(WhatsappIngestionService::class);
        $service->process($event->id);
        $service->process($event->id);
        $this->assertDatabaseCount('leads', 1);
        $this->assertDatabaseCount('whatsapp_messages', 1);
        $this->assertDatabaseCount('lead_enquiries', 1);
        $this->assertSame('WhatsApp', Lead::first()->source);
        $this->assertSame('fixture-click', WhatsappMessage::first()->referral['ctwa_clid']);
        $this->assertStringNotContainsString('Interested in a plot', DB::table('whatsapp_messages')->value('body'));
        $this->assertStringContainsString('Meta click-to-WhatsApp', DB::table('lead_enquiries')->value('metadata'));
        $this->deliver($account, $this->payload('wamid.second', false))->assertOk();
        $service->process(IntegrationEvent::latest('id')->first()->id);
        $this->assertDatabaseCount('leads', 1);
        $this->assertDatabaseCount('lead_enquiries', 1);
        $this->assertDatabaseCount('whatsapp_messages', 1);
    }

    public function test_direct_and_shared_post_messages_are_not_stored_or_notified(): void
    {
        $account = $this->account();
        Queue::fake([ProcessWhatsappEvent::class, SendMobilePush::class]);
        $this->deliver($account, $this->payload('direct', false))->assertOk()->assertJson(['accepted' => 0]);
        $post = $this->payload('post');
        $post['entry'][0]['changes'][0]['value']['messages'][0]['referral']['source_type'] = 'post';
        $this->deliver($account, $post)->assertOk()->assertJson(['accepted' => 0]);
        $this->assertDatabaseCount('integration_events', 0);
        // A previously queued direct message is ignored as well.
        $event = IntegrationEvent::create(['integration_account_id' => $account->id, 'external_id' => 'old-direct-job', 'payload' => ['referral' => []]]);
        app(WhatsappIngestionService::class)->process($event->id);
        $this->assertDatabaseCount('leads', 0);
        $this->assertDatabaseCount('whatsapp_messages', 0);
        $this->assertDatabaseCount('notifications', 0);
        Queue::assertNotPushed(SendMobilePush::class);
    }

    public function test_default_employee_can_change_without_changing_connection_or_ad_rules(): void
    {
        $account = $this->account();
        $settings = $account->settings;
        $settings['ad_routing'] = ['12345' => ['label' => 'Kuberan Nagar', 'assigned_user_id' => $account->assigned_user_id]];
        $account->update(['settings' => $settings]);
        $newEmployee = User::factory()->create(['team_id' => User::find($account->assigned_user_id)->team_id]);
        $url = '/whatsapp/accounts/'.$account->id.'/employee';
        $this->actingAs($newEmployee)->post($url, ['assigned_user_id' => $newEmployee->id])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $invalid = User::factory()->create(['is_available' => false, 'team_id' => $newEmployee->team_id]);
        $this->post($url, ['assigned_user_id' => $invalid->id])->assertUnprocessable();
        $this->post($url, ['assigned_user_id' => $newEmployee->id])->assertRedirect();
        $this->assertSame($newEmployee->id, $account->fresh()->assigned_user_id);
        $this->assertSame($settings, $account->fresh()->settings);
        $this->assertSame('fixture-secret-not-live', $account->fresh()->credentials['app_secret']);
        Queue::fake([ProcessWhatsappEvent::class, SendMobilePush::class]);
        $this->deliver($account->fresh(), $this->payload('new-default'))->assertOk();
        app(WhatsappIngestionService::class)->process(IntegrationEvent::firstOrFail()->id);
        $this->assertSame($newEmployee->id, Lead::firstOrFail()->assigned_user_id);
        Queue::assertPushed(SendMobilePush::class, fn ($job) => $job->userId === $newEmployee->id);
        $this->get('/whatsapp')->assertOk()->assertSee('Save default employee')->assertSee('Unlinked message recovery')->assertDontSee('Ad customer');
    }

    public function test_future_only_capture_ignores_old_history_receipts_and_wrong_numbers(): void
    {
        $account = $this->account();
        Bus::fake();
        $this->deliver($account, $this->payload('old', true, now()->subDays(2)->timestamp))->assertOk()->assertJson(['accepted' => 0]);
        $receipt = $this->payload();
        unset($receipt['entry'][0]['changes'][0]['value']['messages']);
        $receipt['entry'][0]['changes'][0]['value']['statuses'] = [['id' => 'sent', 'status' => 'delivered']];
        $this->deliver($account, $receipt)->assertOk()->assertJson(['accepted' => 0]);
        $history = $this->payload();
        $history['entry'][0]['changes'][0]['field'] = 'history';
        $this->deliver($account, $history)->assertOk()->assertJson(['accepted' => 0]);
        $wrong = $this->payload();
        $wrong['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] = '333';
        $this->deliver($account, $wrong)->assertOk()->assertJson(['accepted' => 0]);
        $this->assertDatabaseCount('integration_events', 0);
    }

    public function test_ad_rules_route_new_customers_and_can_be_updated_and_removed(): void
    {
        $account = $this->account();
        $staff = User::factory()->create(['team_id' => User::find($account->assigned_user_id)->team_id]);
        $this->actingAs($staff)->post('/whatsapp/accounts/'.$account->id.'/routing', [])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post('/whatsapp/accounts/'.$account->id.'/routing', ['source_id' => '12345', 'label' => 'Kuberan Nagar', 'assigned_user_id' => $staff->id])->assertRedirect();
        $this->get('/whatsapp')->assertOk()->assertSee('Kuberan Nagar');
        $this->assertSame('111', $account->fresh()->settings['waba_id']);
        $this->assertSame('fixture-secret-not-live', $account->fresh()->credentials['app_secret']);
        Queue::fake([ProcessWhatsappEvent::class, SendMobilePush::class]);
        $payload = $this->payload('routed');
        $payload['entry'][0]['changes'][0]['value']['messages'][0]['referral']['source_id'] = '12345';
        $this->deliver($account, $payload)->assertOk();
        app(WhatsappIngestionService::class)->process(IntegrationEvent::latest('id')->first()->id);
        $this->assertSame($staff->id, Lead::firstOrFail()->assigned_user_id);
        $this->assertSame('Kuberan Nagar', Lead::firstOrFail()->campaign);
        Queue::assertPushed(SendMobilePush::class, fn ($job) => $job->userId === $staff->id);
        $this->post('/whatsapp/accounts/'.$account->id.'/routing', ['source_id' => '12345', 'label' => 'Green City', 'assigned_user_id' => $account->assigned_user_id])->assertRedirect();
        $this->deliver($account, $this->payload('repeat-routed'))->assertOk();
        app(WhatsappIngestionService::class)->process(IntegrationEvent::latest('id')->first()->id);
        $this->assertDatabaseCount('leads', 1);
        $this->assertSame($staff->id, Lead::firstOrFail()->assigned_user_id);
        $this->delete('/whatsapp/accounts/'.$account->id.'/routing/12345')->assertRedirect();
        $this->assertEmpty($account->fresh()->settings['ad_routing']);
    }

    public function test_ad_enquiry_creates_mobile_visible_lead_and_queues_employee_push(): void
    {
        $account = $this->account();
        Queue::fake([ProcessWhatsappEvent::class, SendMobilePush::class]);
        $this->deliver($account, $this->payload('ad-mobile', true))->assertOk();
        $event = IntegrationEvent::firstOrFail();
        app(WhatsappIngestionService::class)->process($event->id);
        app(WhatsappIngestionService::class)->process($event->id);
        $lead = Lead::firstOrFail();
        $this->assertSame($account->assigned_user_id, $lead->assigned_user_id);
        $this->assertDatabaseCount('leads', 1);
        $this->assertDatabaseCount('notifications', 1);
        Queue::assertPushed(SendMobilePush::class, fn ($job) => $job->userId === $account->assigned_user_id);
        $user = User::findOrFail($account->assigned_user_id);
        $plain = 'whatsapp-mobile-test-token';
        \App\Models\MobileAccessToken::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $plain), 'password_stamp' => hash('sha256', $user->password), 'device_name' => 'Fixture', 'expires_at' => now()->addDay()]);
        $this->withToken($plain)->getJson('/api/mobile/v1/leads')->assertOk()->assertSee('Ad customer')->assertSee('WhatsApp');
    }

    public function test_whatsapp_lead_is_visible_to_assigned_sales_manager_without_branch(): void
    {
        Queue::fake([ProcessWhatsappEvent::class, SendMobilePush::class]);
        $account = $this->account();
        $manager = User::findOrFail($account->assigned_user_id);
        $manager->update(['role' => 'sales_manager', 'branch_id' => null]);
        $this->deliver($account, $this->payload('manager-whatsapp'))->assertOk();
        app(WhatsappIngestionService::class)->process(IntegrationEvent::firstOrFail()->id);
        $lead = Lead::firstOrFail();
        Queue::assertPushed(SendMobilePush::class, fn ($job) => $job->userId === $manager->id);
        $plain = 'manager-whatsapp-token';
        \App\Models\MobileAccessToken::create(['user_id' => $manager->id, 'token_hash' => hash('sha256', $plain), 'password_stamp' => hash('sha256', $manager->password), 'device_name' => 'Fixture', 'expires_at' => now()->addDay()]);

        $this->withToken($plain)->getJson('/api/mobile/v1/leads')->assertOk()->assertSee('Ad customer');
        $this->getJson('/api/mobile/v1/leads/'.$lead->id)->assertOk()->assertJsonPath('id', $lead->id);
    }

    public function test_admin_can_convert_previously_unlinked_ad_message_once(): void
    {
        $account = $this->account();
        Bus::fake([ProcessWhatsappEvent::class]);
        $payload = $this->payload('shared-post');
        $payload['entry'][0]['changes'][0]['value']['messages'][0]['referral']['source_id'] = '120255654933740547';
        
        $this->deliver($account, $payload)->assertOk();
        $event = IntegrationEvent::firstOrFail();
        $event->update(['status' => 'PROCESSED']);
        $data = $event->payload;
        $message = WhatsappMessage::create(['integration_account_id' => $account->id, 'external_id' => $data['external_id'], 'external_key' => hash('sha256', $data['external_id']), 'phone' => $data['phone'], 'contact_name' => $data['name'], 'type' => $data['type'], 'body' => $data['body'], 'referral' => $data['referral'], 'sent_at' => now()]);
        $this->actingAs(User::factory()->create())->post('/whatsapp/messages/'.$message->id.'/lead')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post('/whatsapp/messages/'.$message->id.'/lead')->assertRedirect();
        $this->post('/whatsapp/messages/'.$message->id.'/lead')->assertRedirect();
        $this->assertDatabaseCount('leads', 1);
        $this->assertDatabaseCount('lead_enquiries', 1);
        $this->assertNotNull($message->fresh()->lead_id);
        $this->assertSame('ad', $message->fresh()->referral['source_type']);
        $this->get('/whatsapp')->assertOk()->assertSee('Captured Ad ID')->assertSee('120255654933740547');
        $this->post('/whatsapp/accounts/'.$account->id.'/routing', ['captured_source_id' => '120255654933740547', 'label' => 'Captured project', 'assigned_user_id' => $account->assigned_user_id])->assertRedirect();
        $this->assertSame('Captured project', $account->fresh()->settings['ad_routing']['120255654933740547']['label']);
    }

    public function test_webhook_verification_scoped_inbox_optout_and_retry(): void
    {
        $account = $this->account();
        $this->get('/webhooks/whatsapp/'.$account->id.'?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=123')->assertForbidden();
        $this->get('/webhooks/whatsapp/'.$account->id.'?hub_mode=subscribe&hub_verify_token=fixture-verify-token&hub_challenge=123')->assertOk()->assertSeeText('123');
        Bus::fake([ProcessWhatsappEvent::class]);
        $this->deliver($account, $this->payload())->assertOk();
        app(WhatsappIngestionService::class)->process(IntegrationEvent::first()->id);
        $stop = $this->payload('wamid.stop', false);
        $stop['entry'][0]['changes'][0]['value']['messages'][0]['text']['body'] = 'STOP';
        $this->deliver($account, $stop)->assertOk();
        app(WhatsappIngestionService::class)->process(IntegrationEvent::latest('id')->first()->id);
        $this->assertNull(DB::table('customers')->value('whatsapp_opted_out_at')); 
        $this->actingAs(User::find($account->assigned_user_id))->get('/whatsapp')->assertRedirect('/leads');
        $this->actingAs(User::factory()->create())->get('/whatsapp')->assertRedirect('/leads');
        $this->post('/whatsapp/accounts', [])->assertForbidden();
        $admin = User::factory()->create(['role' => 'admin']);
        $event = IntegrationEvent::first();
        $event->update(['status' => 'FAILED']);
        $this->actingAs($admin)->post('/integrations/'.$event->id.'/retry')->assertRedirect();
        Bus::assertDispatched(ProcessWhatsappEvent::class);
    }
}
