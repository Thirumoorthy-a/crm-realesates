<?php
namespace Tests\Feature;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class ClearEventInboxTest extends TestCase
{
 use RefreshDatabase;
 public function test_confirmed_clear_keeps_leads_history_pending_work_and_new_arrivals(): void
 {
  $admin=User::factory()->create(['role'=>'admin']);
  $account=IntegrationAccount::create(['name'=>'Email','provider'=>'email','settings'=>['mailbox'=>'INBOX','page_id'=>'12345']]);
  $lead=Lead::create(['name'=>'Keep Buyer','source'=>'Website','inquiry'=>'','campaign'=>'','email'=>'']);
  $enquiries=DB::table('lead_enquiries')->count();
  $old=IntegrationEvent::create(['integration_account_id'=>$account->id,'external_id'=>'old','payload'=>['private'=>'data'],'status'=>'FAILED','lead_id'=>$lead->id]);
  $pending=IntegrationEvent::create(['integration_account_id'=>$account->id,'external_id'=>'pending','payload'=>['phone'=>'9876501234']]);
  $this->actingAs($admin)->get('/integrations/clear-inbox')->assertOk()->assertSee('Cancel');
  $this->assertSame(2,IntegrationEvent::inbox()->count());
  $this->post('/integrations/clear-inbox')->assertSessionHasErrors('confirmed');
  $this->assertSame(2,IntegrationEvent::inbox()->count());
  $this->post('/integrations/clear-inbox',['confirmed'=>1])->assertRedirect('/integrations');
  $this->assertSame(0,IntegrationEvent::inbox()->count());
  $this->assertSame('PURGED',$old->fresh()->status);$this->assertSame([],$old->fresh()->payload);
  $this->assertSame('9876501234',$pending->fresh()->payload['phone']);
  $this->assertDatabaseHas('leads',['id'=>$lead->id,'name'=>'Keep Buyer']);$this->assertSame($enquiries,DB::table('lead_enquiries')->count());
  $this->assertSame('INBOX',$account->fresh()->settings['mailbox']);
  $pending->update(['status'=>'PROCESSED']);$this->assertSame('PURGED',$pending->fresh()->status);
  $new=IntegrationEvent::create(['integration_account_id'=>$account->id,'external_id'=>'new','payload'=>[]]);
  $this->assertSame([$new->id],IntegrationEvent::inbox()->pluck('id')->all());
  $this->get('/integrations')->assertOk()->assertViewHas('events',fn($events)=>$events->total()===1);
 }
 public function test_members_cannot_clear_the_inbox(): void
 {
  $this->actingAs(User::factory()->create())->get('/integrations/clear-inbox')->assertForbidden();
  $this->post('/integrations/clear-inbox',['confirmed'=>1])->assertForbidden();
 }
}
