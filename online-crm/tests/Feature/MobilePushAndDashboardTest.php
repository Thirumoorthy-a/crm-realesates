<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Lead;
use App\Models\MobileAccessToken;
use App\Models\Plot;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Services\MobilePushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MobilePushAndDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_firebase_request_is_sent_and_unregistered_tokens_are_removed(): void
    {
        $user = User::factory()->create();
        $device = MobileAccessToken::create(['user_id' => $user->id, 'token_hash' => hash('sha256', 'fixture'), 'password_stamp' => hash('sha256', $user->password), 'device_name' => 'Phone', 'push_token' => 'fixture-fcm', 'push_token_hash' => hash('sha256', 'fixture-fcm'), 'expires_at' => now()->addDay()]);
        $options = ['private_key_bits' => 2048];
        $opensslConfig = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (is_file($opensslConfig)) {
            $options['config'] = $opensslConfig;
        }$key = openssl_pkey_new($options);
        openssl_pkey_export($key, $private, null, $options);
        $file = tempnam(sys_get_temp_dir(), 'crm_fcm_test_');
        file_put_contents($file, json_encode(['client_email' => 'fixture@murugan-crm.iam.gserviceaccount.com', 'private_key' => $private]));
        config(['mobile.firebase_project_id' => 'murugan-crm', 'mobile.firebase_credentials' => $file]);
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'fixture-oauth']), 'fcm.googleapis.com/*' => Http::response(['error' => ['details' => [['errorCode' => 'UNREGISTERED']]]], 404)]);
        try {
            app(MobilePushService::class)->send($device, ['kind' => 'crm_update'], 'New lead');
        } finally {
            unlink($file);
        }
        $this->assertNull($device->fresh()->push_token);
        $this->assertNull($device->fresh()->push_token_hash);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'fcm.googleapis.com') && $request['message']['token'] === 'fixture-fcm' && $request['message']['android']['notification']['sound'] === 'crm_alert');
    }

    public function test_dashboard_sales_are_confirmed_bookings_today_not_all_statuses(): void
    {
        Queue::fake();
        $team = Team::create(['name' => 'Sales']);
        $user = User::factory()->create(['team_id' => $team->id]);
        $lead = Lead::create(['name' => 'Buyer', 'source' => 'Website', 'inquiry' => '', 'campaign' => '', 'email' => '', 'assigned_user_id' => $user->id, 'team_id' => $team->id]);
        $project = Project::create(['name' => 'Plots', 'code' => 'SALES', 'type' => 'Plots']);
        $plot = Plot::create(['project_id' => $project->id, 'number' => '1', 'area_sqft' => 1000, 'price_per_sqft' => 100, 'total_price' => 100000]);
        $base = ['lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'project_id' => $project->id, 'plot_id' => $plot->id, 'sales_executive_id' => $user->id, 'booking_date' => today(), 'booking_amount' => 0, 'total_sale_value' => 100000];
        Booking::create($base + ['status' => 'CONFIRMED', 'idempotency_key' => 'fixture-1']);
        Booking::create($base + ['status' => 'CANCELLED', 'idempotency_key' => 'fixture-2']);
        MobileAccessToken::create(['user_id' => $user->id, 'token_hash' => hash('sha256', 'fixture-mobile'), 'password_stamp' => hash('sha256', $user->password), 'device_name' => 'Phone', 'expires_at' => now()->addDay()]);
        $this->withToken('fixture-mobile')->getJson('/api/mobile/v1/dashboard')->assertOk()->assertJsonPath('today_sales', 1)->assertJsonPath('today_sales_value', fn ($value) => (float) $value === 100000.0);
    }
}
