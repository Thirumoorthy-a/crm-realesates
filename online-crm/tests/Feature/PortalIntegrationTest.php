<?php

namespace Tests\Feature;

use App\Jobs\ProcessIntegrationEvent;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PortalIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_portal_creation_mapping_token_rotation_and_permissions(): void
    {
        $team = Team::create(['name' => 'Portal team']);
        $employee = User::factory()->create(['team_id' => $team->id]);
        $data = ['name' => 'Housing project', 'portal' => 'Housing.com', 'campaign' => 'Green City', 'assigned_user_id' => $employee->id, 'field_map' => ['phone' => 'buyer.mobile']];
        $this->actingAs($employee)->post('/integrations/portals', $data)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get('/integrations')->assertOk()->assertSee('Bring every enquiry')->assertSee('Housing.com')->assertSee('JustDial');
        $response = $this->post('/integrations/portals', $data)->assertRedirect()->assertSessionHas('portal_setup');
        $token = session('portal_setup.token');
        $account = IntegrationAccount::firstOrFail();
        $this->assertSame('AWAITING_PROVIDER', $account->status);
        $this->assertSame(hash('sha256', $token), $account->credentials['token_hash']);
        $this->assertStringNotContainsString($token, DB::table('integration_accounts')->value('credentials'));
        $this->put('/integrations/portals/'.$account->id, $data + ['field_map' => ['phone' => 'buyer.mobile']])->assertRedirect();
        $this->assertSame(hash('sha256', $token), $account->fresh()->credentials['token_hash']);
        $this->post('/integrations/portals/'.$account->id.'/token', ['confirmed' => true])->assertRedirect();
        $replacementToken = session('portal_setup.token');
        $this->assertNotSame(hash('sha256', $token), $account->fresh()->credentials['token_hash']);
        $this->withToken($token)->postJson('/webhooks/portals/'.$account->id, [])->assertUnauthorized();
        $this->post('/integrations/portals/'.$account->id.'/toggle')->assertRedirect();
        $this->assertFalse($account->fresh()->is_active);
        $this->withToken($replacementToken)->postJson('/webhooks/portals/'.$account->id, [])->assertNotFound();
        $this->post('/integrations/portals/'.$account->id.'/toggle')->assertRedirect();
        $this->assertTrue($account->fresh()->is_active);
    }

    public function test_each_portal_webhook_captures_once_and_assigns_correct_source(): void
    {
        Bus::fake([ProcessIntegrationEvent::class]);
        $team = Team::create(['name' => 'Capture team']);
        $employee = User::factory()->create(['team_id' => $team->id]);
        foreach (array_keys(config('portals')) as $i => $portal) {
            $account = IntegrationAccount::create(['provider' => 'portal', 'name' => $portal, 'assigned_user_id' => $employee->id, 'is_active' => true, 'status' => 'AWAITING_PROVIDER', 'credentials' => ['token_hash' => hash('sha256', 'fixture-portal-token')], 'settings' => ['portal' => $portal, 'campaign' => 'Portal project', 'field_map' => ['phone' => 'buyer.mobile']]]);
            $body = ['external_id' => 'portal-enquiry', 'name' => 'Portal buyer '.$i, 'buyer' => ['mobile' => '98765432'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)], 'source' => 'Spoofed', 'inquiry' => 'Plot details'];
            $url = '/webhooks/portals/'.$account->id;
            $this->withHeader('Authorization','')->postJson($url, $body)->assertUnauthorized();
            $this->withToken('fixture-portal-token')->postJson($url, $body)->assertAccepted()->assertJson(['accepted'=>true]);
            $this->withToken('fixture-portal-token')->postJson($url, $body)->assertAccepted()->assertJson(['accepted'=>false]);
            $event = IntegrationEvent::where('integration_account_id', $account->id)->firstOrFail();
            (new ProcessIntegrationEvent($event->id))->handle();
            $lead = Lead::findOrFail($event->fresh()->lead_id);
            $this->assertSame($portal, $lead->source);
            $this->assertSame($employee->id, $lead->assigned_user_id);
            $this->assertSame('Portal project', $lead->campaign);
            $this->assertSame('RECEIVING', $account->fresh()->status);
            $bad = $body; $bad['external_id'] = 'bad'; $bad['buyer']['mobile'] = '123';
            $this->withToken('fixture-portal-token')->postJson($url, $bad)->assertUnprocessable();
        }
        $this->assertDatabaseCount('leads', count(config('portals')));
        $this->assertDatabaseCount('integration_events', count(config('portals')));
    }

    public function test_portal_email_formats_use_strict_sender_domains_and_ignore_promotions(): void
    {
        $parser = app(\App\Services\LeadEmailParser::class);
        foreach (['housing.com'=>'Housing.com', 'justdial.com'=>'JustDial', 'indiaproperty.com'=>'IndiaProperty'] as $domain=>$source) {
            $this->assertSame($source, $parser->sourceFor('leads@'.$domain));
            $this->assertNull($parser->sourceFor('leads@'.$domain.'.example.net'));
            $this->assertNull($parser->parse('Upgrade your account', 'Call support on 9876543210', 'leads@'.$domain));
            $lead = $parser->parse('Buyer enquiry', "Name: Fixture Buyer\nMobile: 9876543210\nEmail: fixture@example.test", 'leads@'.$domain);
            $this->assertNotNull($lead);
        }
    }
}
