<?php
namespace Tests\Feature;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\Lead;
use App\Models\User;
use App\Jobs\ProcessIntegrationEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
class EventInboxRetentionTest extends TestCase
{
 use RefreshDatabase;
 public function test_inbox_rolls_at_200_without_deleting_leads_or_dedupe_receipts(): void
 {
  $account=IntegrationAccount::create(['provider'=>'website','name'=>'Website','is_active'=>true]);
  $lead=Lead::create(['name'=>'Keep Buyer','phone'=>'9876501234','source'=>'Website','inquiry'=>'','campaign'=>'','email'=>'']);
  for($i=1;$i<=202;$i++)IntegrationEvent::create(['integration_account_id'=>$account->id,'external_id'=>'event-'.$i,'payload'=>['name'=>'Private payload'],'status'=>'PROCESSED','lead_id'=>$lead->id,'error'=>'Old error']);
  $this->assertSame(200,IntegrationEvent::inbox()->count());
  $this->assertSame('event-3',IntegrationEvent::inbox()->oldest('id')->first()->external_id);
  $old=IntegrationEvent::where('external_id','event-1')->firstOrFail();
  $this->assertSame('PURGED',$old->status);$this->assertSame([],$old->payload);$this->assertNull($old->error);
  $duplicate=IntegrationEvent::firstOrCreate(['integration_account_id'=>$account->id,'external_id'=>'event-1'],['payload'=>['name'=>'Duplicate']]);
  $this->assertFalse($duplicate->wasRecentlyCreated);
  Http::preventStrayRequests();(new ProcessIntegrationEvent($old->id))->handle();
  $this->assertDatabaseHas('leads',['id'=>$lead->id,'name'=>'Keep Buyer']);
  $this->actingAs(User::factory()->create(['role'=>'super_admin']))->get('/integrations')->assertOk()->assertViewHas('events',fn($events)=>$events->total()===200);
 }
 public function test_old_pending_work_keeps_payload_until_finished(): void
 {
  $account=IntegrationAccount::create(['provider'=>'website','name'=>'Website','is_active'=>true]);
  $pending=IntegrationEvent::create(['integration_account_id'=>$account->id,'external_id'=>'pending','payload'=>['phone'=>'9876501234']]);
  for($i=0;$i<200;$i++)IntegrationEvent::create(['integration_account_id'=>$account->id,'external_id'=>'new-'.$i,'payload'=>[],'status'=>'FAILED']);
  $this->assertSame('9876501234',$pending->fresh()->payload['phone']);
  $this->assertSame(200,IntegrationEvent::inbox()->count());
  $pending->update(['status'=>'PROCESSED']);
  $this->assertSame('PURGED',$pending->fresh()->status);$this->assertSame([],$pending->fresh()->payload);
 }
}
