<?php
namespace Tests\Feature;

use App\Jobs\ProcessIntegrationEvent;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Models\Lead;
use App\Models\MobileAccessToken;
use App\Models\Team;
use App\Models\User;
use App\Notifications\CrmNotification;
use App\Services\AssignmentService;
use App\Services\LeadAssignmentInbox;
use App\Services\LeadIntakeService;
use App\Services\WhatsappIngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LeadAssignmentInboxTest extends TestCase
{
    use RefreshDatabase;
    private function token(User $user): void
    {
        $plain='assignment-inbox-fixture-'.$user->id;
        MobileAccessToken::create(['user_id'=>$user->id,'token_hash'=>hash('sha256',$plain),'password_stamp'=>hash('sha256',$user->password),'device_name'=>'Fixture','expires_at'=>now()->addDay()]);
        $this->withToken($plain);
    }
    private function employee(): User {return User::factory()->create(['team_id'=>Team::create(['name'=>'Sales '.uniqid()])->id]);}
    private function lead(int $n=1): Lead {return Lead::create(['name'=>'Buyer '.$n,'phone'=>'987650000'.$n,'phone_normalized'=>'91987650000'.$n,'source'=>'WhatsApp','campaign'=>'Green City','inquiry'=>'Plot enquiry']);}

    public function test_inline_assignment_is_admin_only_atomic_and_retry_safe(): void
    {
        Notification::fake();
        $admin=User::factory()->create(['role'=>'super_admin']);$target=$this->employee();$other=$this->employee();$lead=$this->lead();
        $this->token($target);
        $this->postJson('/api/mobile/v1/leads/'.$lead->id.'/quick-assign',['assigned_user_id'=>$other->id,'idempotency_key'=>'fixture-inline-0001'])->assertForbidden();
        $this->getJson('/api/mobile/v1/admin/assignment-summary')->assertForbidden();
        $this->token($admin);
        $payload=['assigned_user_id'=>$target->id,'idempotency_key'=>'fixture-inline-0001'];
        $this->postJson('/api/mobile/v1/leads/'.$lead->id.'/quick-assign',$payload)->assertOk();
        $this->postJson('/api/mobile/v1/leads/'.$lead->id.'/quick-assign',$payload)->assertOk();
        $this->postJson('/api/mobile/v1/leads/'.$lead->id.'/quick-assign',['assigned_user_id'=>$other->id,'idempotency_key'=>'fixture-inline-0002'])->assertConflict();
        $this->assertSame($target->id,$lead->fresh()->assigned_user_id);
        $this->assertDatabaseCount('lead_assignments',1);
        Notification::assertSentToTimes($target,CrmNotification::class,1);
        $this->getJson('/api/mobile/v1/leads')->assertOk()->assertJsonPath('data.0.can_quick_assign',false)->assertJsonPath('data.0.assignment_mode','manual');
    }

    public function test_web_rows_only_offer_quick_assignment_for_unassigned_leads(): void
    {
        Notification::fake();$admin=User::factory()->create(['role'=>'super_admin']);$target=$this->employee();
        $waiting=$this->lead();
        $assigned=app(LeadIntakeService::class)->create(['name'=>'Auto buyer','phone'=>'9876500002','phone_normalized'=>'919876500002','source'=>'Facebook Ads','inquiry'=>'','campaign'=>'Kuberan Nagar'],$target);
        $this->actingAs($admin)->get('/leads')->assertOk()->assertSee('Auto-assigned today')
            ->assertSee('data-quick-assign="'.$waiting->id.'"',false)->assertDontSee('data-quick-assign="'.$assigned->id.'"',false)->assertSee('Automatically assigned');
        $this->get('/leads?unassigned=1')->assertOk()->assertSee('Buyer 1')->assertDontSee('Auto buyer');
        $this->from('/leads')->post('/leads/'.$waiting->id.'/quick-assign',['assigned_user_id'=>$target->id,'idempotency_key'=>'fixture-web-inline-0001'])->assertRedirect('/leads');
    }

    public function test_summary_counts_distinct_latest_assignments_and_excludes_yesterday(): void
    {
        Notification::fake();$admin=User::factory()->create(['role'=>'super_admin']);$target=$this->employee();
        $auto=app(LeadIntakeService::class)->create(['name'=>'Auto buyer','phone'=>'9876500002','phone_normalized'=>'919876500002','source'=>'Facebook Ads','inquiry'=>'','campaign'=>'Kuberan'],$target);
        $manual=$this->lead();$old=$this->lead(3);
        app(AssignmentService::class)->assign($manual,$target,$admin,'Fixture','fixture-stats-manual-1');
        app(AssignmentService::class)->assign($manual,$target,$admin,'Fixture retry with new key','fixture-stats-manual-2');
        app(AssignmentService::class)->assign($old,$target,$admin,'Yesterday','fixture-stats-old-0001');
        DB::table('lead_assignments')->where('lead_id',$old->id)->update(['created_at'=>now()->subDay()]);
        $waiting=$this->lead(4);
        $summary=app(LeadAssignmentInbox::class)->summary($admin);
        $this->assertSame(1,$summary['automatic_today']);$this->assertSame(1,$summary['manual_today']);$this->assertSame(1,$summary['unassigned']);
        $this->assertSame(4,$summary['ad_leads_today']);
        $this->assertSame('automatic',LeadAssignmentInbox::mode($auto->fresh()));
    }

    public function test_latest_referral_provenance_is_visible_without_borrowing_an_old_page(): void
    {
        $admin=User::factory()->create(['role'=>'super_admin']);$this->token($admin);$lead=$this->lead();
        DB::table('lead_enquiries')->where('lead_id',$lead->id)->update(['source'=>'Facebook Ads','metadata'=>json_encode(['meta_page_name'=>'Old page','meta_form_name'=>'Old form'])]);
        DB::table('lead_enquiries')->insert(['lead_id'=>$lead->id,'source'=>'WhatsApp','campaign'=>'Green City ad','metadata'=>json_encode(['referral'=>['source_type'=>'ad','source_id'=>'120255654933740547','headline'=>'Garden plots']]),'created_at'=>now(),'updated_at'=>now()]);
        $this->getJson('/api/mobile/v1/leads')->assertOk()->assertJsonPath('data.0.origin.ad_id','120255654933740547')
            ->assertJsonPath('data.0.origin.campaign','Green City ad')->assertJsonPath('data.0.origin.page_name',null)->assertJsonPath('data.0.can_quick_assign',true);
    }

    public function test_valid_whatsapp_ad_is_saved_unassigned_when_employee_is_full(): void
    {
        Notification::fake();$admin=User::factory()->create(['role'=>'super_admin']);$target=$this->employee();$target->update(['assignment_capacity'=>0]);
        $account=IntegrationAccount::create(['name'=>'WhatsApp fixture','provider'=>'whatsapp','assigned_user_id'=>$target->id,'is_active'=>true,'credentials'=>[],'settings'=>[]]);
        $event=IntegrationEvent::create(['integration_account_id'=>$account->id,'external_id'=>'fixture-whatsapp-fallback','payload'=>['external_id'=>'fixture-message','phone'=>'919876500001','name'=>'Ad buyer','body'=>'Interested','timestamp'=>now()->timestamp,'type'=>'text','referral'=>['source_type'=>'ad','source_id'=>'120255654933740547']]]);
        app(WhatsappIngestionService::class)->process($event->id);
        $this->assertSame('PROCESSED',$event->fresh()->status);$this->assertNull(Lead::firstOrFail()->assigned_user_id);
        app(WhatsappIngestionService::class)->process($event->id);
        $this->assertDatabaseCount('leads',1);Notification::assertSentToTimes($admin,CrmNotification::class,1);
    }

    public function test_email_enquiry_is_saved_unassigned_if_no_employee_is_configured(): void
    {
        Notification::fake();User::factory()->create(['role'=>'super_admin']);
        $account=IntegrationAccount::create(['name'=>'Email fixture','provider'=>'email','is_active'=>true,'credentials'=>[],'settings'=>[]]);
        $event=IntegrationEvent::create(['integration_account_id'=>$account->id,'external_id'=>'fixture-email-fallback','payload'=>['name'=>'Portal buyer','phone'=>'9876500001','source'=>'Magicbricks']]);
        (new ProcessIntegrationEvent($event->id))->handle();
        $this->assertSame('PROCESSED',$event->fresh()->status);$this->assertNull(Lead::firstOrFail()->assigned_user_id);
    }
}
