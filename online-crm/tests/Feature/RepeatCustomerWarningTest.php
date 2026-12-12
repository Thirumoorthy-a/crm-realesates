<?php
namespace Tests\Feature;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class RepeatCustomerWarningTest extends TestCase
{
 use RefreshDatabase;
 private function lead(array $data=[]): Lead
 {
  return Lead::create(array_replace(['name'=>'Buyer','source'=>'Website','inquiry'=>'','campaign'=>'','email'=>'','stage'=>'CLOSED_LOST'],$data));
 }
 public function test_multiple_enquiries_show_warning_but_single_enquiry_does_not(): void
 {
  $admin=User::factory()->create(['role'=>'admin']);$lead=$this->lead();
  $this->actingAs($admin)->get('/leads')->assertOk()->assertDontSee('Repeat customer');
  DB::table('lead_enquiries')->insert(['lead_id'=>$lead->id,'source'=>'Magicbricks','created_at'=>now(),'updated_at'=>now()]);
  $this->get('/leads')->assertOk()->assertSee('Repeat customer')->assertSee('2 enquiries on this lead')->assertDontSee('@if', false)->assertDontSee('@endif', false);
 }
 public function test_same_customer_other_lead_is_counted_only_when_visible(): void
 {
  $member=User::factory()->create();$other=User::factory()->create();
  $first=$this->lead(['assigned_user_id'=>$member->id]);
  $this->lead(['customer_id'=>$first->customer_id,'assigned_user_id'=>$other->id]);
  $this->actingAs($member)->get('/leads')->assertOk()->assertDontSee('Repeat customer');
  $this->actingAs(User::factory()->create(['role'=>'admin']))->get('/leads')->assertOk()->assertSee('Repeat customer')->assertSee('2 customer leads');
 }
}
