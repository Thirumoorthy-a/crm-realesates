<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\Lead;
use App\Models\Plot;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Models\Team;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\BookingService;
use App\Services\WhatsappIngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class FinalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_logo_upload_requires_admin_and_serves_only_selected_public_branding(): void
    {
        Storage::fake('local');
        Company::forceCreate(['id' => 1, 'name' => 'Company branding']);
        $admin = User::factory()->create(['role' => 'admin']);
        $file = UploadedFile::fake()->createWithContent('logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j9fQAAAAASUVORK5CYII='));
        $this->actingAs($admin)->post('/company/logo', ['logo' => $file])->assertRedirect();
        $company = Company::find(1);
        $this->assertNotEmpty($company->logo_path);
        $this->post('/logout')->assertRedirect();
        $this->get('/branding/logo')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs(User::factory()->create())->post('/company/logo', [])->assertForbidden();
    }

    public function test_whatsapp_configuration_is_future_only_and_never_flashes_app_secret(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $team = Team::create(['name' => 'New WhatsApp team']);
        $executive = User::factory()->create(['team_id' => $team->id]);
        $this->actingAs($admin)->post('/whatsapp/accounts', ['app_secret' => 'secret-must-not-flash'])->assertSessionHasErrors('name')->assertSessionMissing('_old_input.app_secret');
        $this->post('/whatsapp/accounts', ['name' => 'My WhatsApp', 'waba_id' => '123', 'phone_number_id' => '456', 'app_secret' => 'secret-must-not-flash', 'assigned_user_id' => $executive->id, 'capture_organic' => false, 'retention_days' => 30])->assertRedirect()->assertSessionHas('whatsapp_setup');
        $account = IntegrationAccount::firstOrFail();
        $this->assertSame('AWAITING_WEBHOOK', $account->status);
        $this->assertFalse($account->settings['capture_organic']);
        $this->assertNotEmpty($account->settings['capture_since']);
        $this->assertStringNotContainsString('secret-must-not-flash', DB::table('integration_accounts')->value('credentials'));
        $this->get('/whatsapp')->assertOk()->assertDontSee('secret-must-not-flash');
    }

    public function test_sold_plot_requires_full_collection_and_cannot_be_released_by_cancellation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $lead = Lead::create(['name' => 'Buyer', 'source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $admin->id]);
        $project = Project::create(['code' => 'SOLD', 'name' => 'Estate', 'type' => 'Plots']);
        $plot = Plot::create(['project_id' => $project->id, 'number' => 'S1', 'area_sqft' => '100', 'price_per_sqft' => '1', 'total_price' => '100']);
        $this->actingAs($admin)->put('/inventory/'.$plot->id.'/status', ['status' => 'Reserved', 'reason' => 'Reservation'])->assertRedirect();
        $this->assertSame('Reserved', $plot->fresh()->status);
        $this->put('/inventory/'.$plot->id.'/status', ['status' => 'Available', 'reason' => 'Release reservation'])->assertRedirect();
        $booking = app(BookingService::class)->book($lead, $plot->fresh(), ['booking_date' => today()->toDateString(), 'booking_amount' => '10', 'total_sale_value' => '100', 'idempotency_key' => (string) Str::uuid()], $admin);
        $this->put('/inventory/'.$plot->id.'/status', ['status' => 'Sold', 'reason' => 'Complete sale'])->assertSessionHasErrors('status');
        app(BookingService::class)->payment($booking, ['amount' => '100', 'paid_on' => today()->toDateString(), 'method' => 'UPI', 'kind' => 'COLLECTION', 'reference' => 'SALE-1'], $admin);
        $this->put('/inventory/'.$plot->id.'/status', ['status' => 'Sold', 'reason' => 'Complete sale'])->assertRedirect();
        $this->assertSame('CLOSED_WON', $lead->fresh()->stage);
        $this->post('/bookings/'.$booking->id.'/cancel', ['reason' => 'Attempt to release sold plot'])->assertSessionHasErrors('booking');
        $this->assertSame('Sold', $plot->fresh()->status);
    }

    public function test_call_notes_next_task_and_visit_reminders_are_recorded_once(): void
    {
        $owner = User::factory()->create();
        $lead = Lead::create(['source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $owner->id]);
        $this->actingAs($owner)->post('/leads/'.$lead->id.'/activities', ['type' => 'Call', 'outcome' => 'Interested', 'remarks' => 'Discussed budget', 'next_due_at' => now()->addDay()->toDateTimeString()])->assertRedirect();
        $this->assertSame('Interested', $lead->fresh()->disposition);
        $this->assertDatabaseCount('followup_tasks', 1);
        $project = Project::create(['code' => 'VISIT', 'name' => 'Estate', 'type' => 'Plots']);
        SiteVisit::create(['lead_id' => $lead->id, 'project_id' => $project->id, 'assigned_user_id' => $owner->id, 'scheduled_at' => now()->addHours(2)]);
        $this->artisan('crm:remind-visits')->assertSuccessful();
        $this->artisan('crm:remind-visits')->assertSuccessful();
        $this->assertSame(1, $owner->notifications()->count());
        $this->actingAs(User::factory()->create())->post('/leads/'.$lead->id.'/activities', ['type' => 'Call', 'outcome' => 'Other', 'remarks' => 'Private'])->assertForbidden();
    }

    public function test_whatsapp_retention_removes_message_content_and_disables_old_replays(): void
    {
        $account = IntegrationAccount::create(['provider' => 'whatsapp', 'name' => 'Retention fixture', 'is_active' => true, 'settings' => ['retention_days' => 1]]);
        WhatsappMessage::create(['integration_account_id' => $account->id, 'external_id' => 'old', 'external_key' => hash('sha256', 'old'), 'phone' => '919876543210', 'type' => 'text', 'body' => 'Old message content', 'sent_at' => now()->subDays(2)]);
        $event = IntegrationEvent::create(['integration_account_id' => $account->id, 'external_id' => 'old', 'payload' => ['body' => 'Old message content'], 'status' => 'PROCESSED']);
        DB::table('integration_events')->where('id', $event->id)->update(['created_at' => now()->subDays(2)]);
        $this->artisan('crm:purge-whatsapp')->assertSuccessful();
        $this->assertDatabaseCount('whatsapp_messages', 0);
        $this->assertSame('PURGED', $event->fresh()->status);
        $this->assertSame([], $event->fresh()->payload);
        app(WhatsappIngestionService::class)->process($event->id);
        $this->assertDatabaseCount('leads', 0);
    }
}
