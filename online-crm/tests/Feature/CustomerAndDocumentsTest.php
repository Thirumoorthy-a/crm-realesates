<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Plot;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Services\BookingService;
use App\Services\CustomerMergeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerAndDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_contact_edit_and_independent_project_enquiry_preserve_identity(): void
    {
        $team = Team::create(['name' => 'Sales']);
        $admin = User::factory()->create(['role' => 'admin', 'team_id' => $team->id]);
        $executive = User::factory()->create(['team_id' => $team->id]);
        $lead = Lead::create(['name' => 'Customer', 'phone' => '9876543210', 'phone_normalized' => '919876543210', 'source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $executive->id, 'team_id' => $team->id]);
        $customer = Customer::findOrFail($lead->customer_id);
        $project = Project::create(['code' => 'P1', 'name' => 'Project One', 'type' => 'Plots']);
        $project->teams()->attach($team);
        $this->actingAs($admin)->get('/customers')->assertOk()->assertSee('Customer');
        $this->put('/customers/'.$customer->id, ['name' => 'Customer updated', 'alternate_phone' => '9876543211', 'city' => 'Chennai'])->assertRedirect();
        $this->post('/customers/'.$customer->id.'/enquiry', ['project_id' => $project->id, 'source' => 'Walk-in', 'reference_lead_id' => $lead->id])->assertRedirect();
        $this->post('/customers/'.$customer->id.'/enquiry', ['project_id' => $project->id, 'source' => 'Walk-in', 'reference_lead_id' => $lead->id])->assertRedirect();
        $this->assertDatabaseCount('leads', 2);
        $this->assertDatabaseCount('customers', 1);
        $this->assertSame('Website', $lead->fresh()->source);
        $this->get('/customers/'.$customer->id)->assertOk()->assertSee('Customer updated');
        $this->actingAs(User::factory()->create())->get('/customers/'.$customer->id)->assertNotFound();
    }

    public function test_merge_retains_source_identity_and_moves_lead_relationships(): void
    {
        $one = Lead::create(['name' => 'One', 'source' => 'Website', 'inquiry' => '']);
        $project = Project::create(['code' => 'P2', 'name' => 'Other project', 'type' => 'Plots']);
        $two = Lead::create(['name' => 'Two', 'source' => 'WhatsApp', 'project_id' => $project->id, 'inquiry' => '']);
        app(CustomerMergeService::class)->merge(Customer::find($one->customer_id), Customer::find($two->customer_id), 'Confirmed duplicate');
        $this->assertSame($two->customer_id, $one->fresh()->customer_id);
        $this->assertDatabaseCount('customers', 2);
        $this->assertDatabaseCount('lead_enquiries', 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.merged']);
    }

    public function test_documents_are_private_and_booking_schedule_and_pdf_are_scoped(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $lead = Lead::create(['name' => 'Buyer', 'source' => 'Website', 'inquiry' => '', 'assigned_user_id' => $admin->id]);
        $project = Project::create(['code' => 'P3', 'name' => 'Estate', 'type' => 'Plots']);
        $plot = Plot::create(['project_id' => $project->id, 'number' => 'A1', 'area_sqft' => '1000', 'price_per_sqft' => '100', 'total_price' => '100000']);
        $this->actingAs($admin)->post('/documents/lead/'.$lead->id, ['document' => UploadedFile::fake()->create('approval.pdf', 10, 'application/pdf')])->assertRedirect();
        $file = DB::table('attachments')->first();
        Storage::disk('local')->assertExists($file->path);
        $this->get('/document-download/'.$file->id)->assertOk();
        $booking = app(BookingService::class)->book($lead, $plot, ['booking_date' => today()->toDateString(), 'booking_amount' => '10.00', 'total_sale_value' => '100.00', 'idempotency_key' => (string) Str::uuid()], $admin);
        $this->post('/bookings/'.$booking->id.'/schedule', ['label' => 'First instalment', 'due_on' => today()->addWeek()->toDateString(), 'amount' => '60.00'])->assertRedirect();
        $this->post('/bookings/'.$booking->id.'/schedule', ['label' => 'Exceeds sale value', 'due_on' => today()->addWeeks(2)->toDateString(), 'amount' => '60.00'])->assertSessionHasErrors('amount');
        $this->get('/bookings/'.$booking->id.'/schedule')->assertOk()->assertSee('First instalment');
        $pdf = $this->get('/bookings/'.$booking->id.'/receipt')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->actingAs(User::factory()->create())->get('/document-download/'.$file->id)->assertNotFound();
        $this->get('/bookings/'.$booking->id.'/receipt')->assertNotFound();
    }
}
