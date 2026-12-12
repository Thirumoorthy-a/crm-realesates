<?php
namespace Tests\Feature;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class EnquiryHistoryDetailsTest extends TestCase
{
 use RefreshDatabase;
 public function test_each_enquiry_shows_its_own_page_form_date_and_answers(): void
 {
  $lead=Lead::create(['name'=>'Buyer','source'=>'Facebook Ads','inquiry'=>'','campaign'=>'','email'=>'']);
  $first=DB::table('lead_enquiries')->where('lead_id',$lead->id)->first();
  DB::table('lead_enquiries')->where('id',$first->id)->update(['created_at'=>'2026-11-26 15:37:04','external_id'=>'111111','metadata'=>json_encode(['meta_page_name'=>'Murugan Land Developers','meta_form_name'=>'ALD Gold Offer','meta_page_id'=>'109796725545064'])]);
  DB::table('lead_enquiries')->insert(['lead_id'=>$lead->id,'source'=>'Facebook Ads','external_id'=>'222222','created_at'=>'2026-11-26 15:46:04','updated_at'=>now(),'metadata'=>json_encode(['meta_page_name'=>'Krishna Land Developer','meta_form_name'=>'bigboss','meta_form_id'=>'999999','enquiry_details'=>['name'=>'Buyer','phone'=>'9876501234','inquiry'=>'Plot size: 1200 sqft <script>bad</script>']])]);
  $this->actingAs(User::factory()->create(['role'=>'admin']))->get('/leads/'.$lead->id)->assertOk()->assertSee('Murugan Land Developers')->assertSee('ALD Gold Offer')->assertSee('Krishna Land Developer')->assertSee('bigboss')->assertSee('26 Nov 2026, 03:37 PM')->assertSee('26 Nov 2026, 03:46 PM')->assertSee('111111')->assertSee('222222')->assertSee('Plot size: 1200 sqft')->assertDontSee('<script>bad</script>',false)->assertDontSee('@endif',false);
  $this->actingAs(User::factory()->create())->get('/leads/'.$lead->id)->assertNotFound();
 }
}
