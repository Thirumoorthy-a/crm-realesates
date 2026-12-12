<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Plot;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Services\AssignmentService;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SalesOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_lead_details_repeated_enquiries_and_reopen_history_are_scoped(): void
    {
        $user = User::factory()->create();
        $lead = Lead::create(['name' => 'Customer', 'source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $user->id]);
        $this->assertNotNull($lead->customer_id);
        $this->assertSame('LD-'.sprintf('%06d', $lead->id), $lead->lead_number);
        $this->actingAs($user)->get('/leads/'.$lead->id)->assertOk();
        $this->post('/leads/'.$lead->id.'/enquiries', ['source' => 'Referral', 'campaign' => 'Friend'])->assertRedirect();
        $this->assertDatabaseCount('lead_enquiries', 2);
        $this->assertSame('Website', $lead->fresh()->source);
        $data = ['name' => 'Customer', 'stage' => 'CLOSED_LOST', 'priority' => 'High'];
        $this->put('/leads/'.$lead->id, $data)->assertSessionHasErrors('lost_reason');
        $this->put('/leads/'.$lead->id, $data + ['lost_reason' => 'Budget mismatch'])->assertRedirect();
        $data['stage'] = 'INTERESTED';
        $this->put('/leads/'.$lead->id, $data)->assertRedirect();
        $this->assertDatabaseCount('audit_logs', 2);
        $this->actingAs(User::factory()->create())->get('/leads/'.$lead->id)->assertNotFound();
    }

    public function test_assignment_is_idempotent_and_checks_project_capacity_and_availability(): void
    {
        $team = Team::create(['name' => 'Team']);
        $target = User::factory()->create(['team_id' => $team->id, 'assignment_capacity' => 1]);
        $actor = User::factory()->create(['role' => 'admin']);
        $lead = Lead::create(['name' => 'Transfer', 'source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $actor->id]);
        $key = (string) Str::uuid();
        $service = app(AssignmentService::class);
        $service->assign($lead, $target, $actor, 'Team routing', $key);
        $service->assign($lead, $target, $actor, 'Team routing', $key);
        $this->assertDatabaseCount('lead_assignments', 1);
        $this->assertSame($target->id, $lead->fresh()->assigned_user_id);
        $second = Lead::create(['source' => 'Website', 'inquiry' => '']);
        $this->expectException(ValidationException::class);
        $service->assign($second, $target, $actor, 'Capacity test', (string) Str::uuid());
    }

    public function test_bookings_prevent_double_booking_and_payments_use_decimal_limits(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $project = Project::create(['name' => 'Estate', 'code' => 'EST', 'type' => 'Plots']);
        $plot = Plot::create(['project_id' => $project->id, 'number' => '1', 'area_sqft' => '1000.00', 'price_per_sqft' => '100.00', 'total_price' => '100000.00']);
        $lead = Lead::create(['name' => 'Buyer', 'source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $admin->id]);
        $service = app(BookingService::class);
        $data = ['booking_date' => today()->toDateString(), 'booking_amount' => '10.10', 'total_sale_value' => '100.10', 'idempotency_key' => (string) Str::uuid()];
        $booking = $service->book($lead, $plot, $data, $admin);
        $this->assertSame($booking->id, $service->book($lead, $plot, $data, $admin)->id);
        try {
            $data['idempotency_key'] = (string) Str::uuid();
            $service->book($lead, $plot, $data, $admin);
            $this->fail('Second booking must fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('plot_id', $e->errors());
        }
        $this->assertDatabaseCount('bookings', 1);
        $payment = ['amount' => '100.10', 'paid_on' => today()->toDateString(), 'method' => 'UPI', 'reference' => 'TX1', 'kind' => 'COLLECTION'];
        $service->payment($booking, $payment, $admin);
        $this->assertDatabaseHas('payments', ['amount' => '100.10']);
        $this->get('/inventory')->assertOk();
        $this->get('/bookings')->assertOk()->assertSee('Buyer');
        $this->assertSame('BOOKED', $lead->fresh()->stage);
        $this->assertNotSame('Won', $lead->fresh()->status);
        $service->cancel($booking, 'Buyer requested cancellation');
        $this->assertSame('Available', $plot->fresh()->status);
        $payment['reference'] = 'REF1';
        $payment['kind'] = 'REFUND';
        $service->payment($booking, $payment, $admin);
        $this->assertDatabaseCount('payments', 2);
        $this->assertNull($booking->fresh()->active_plot_id);
        $this->actingAs(User::factory()->create())->get('/bookings')->assertDontSee('Buyer');
        $this->post('/bookings/'.$booking->id.'/payments', [])->assertForbidden();
    }
}
