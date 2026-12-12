<?php
namespace Tests\Feature;
use App\Jobs\ProcessIntegrationEvent;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
class MetaFetchDiagnosticsTest extends TestCase
{
 use RefreshDatabase;
 public function test_api_error_code_is_visible_without_exposing_response_or_token(): void
 {
  $account=IntegrationAccount::create(['provider'=>'meta','name'=>'Meta','is_active'=>true,'credentials'=>['page_access_token'=>'private-fixture-token']]);
  $event=IntegrationEvent::create(['integration_account_id'=>$account->id,'external_id'=>'123456789','payload'=>[]]);
  Http::fake(['graph.facebook.com/*'=>Http::response(['error'=>['code'=>190,'error_subcode'=>463,'message'=>'private-fixture-token and buyer-private-data']],400)]);
  $job=new ProcessIntegrationEvent($event->id);
  try {$job->handle();$this->fail('Expected Meta error');} catch (\RuntimeException $exception) {$job->failed($exception);}
  $error=$event->fresh()->error;$this->assertStringContainsString('code 190, subcode 463',$error);$this->assertStringContainsString('invalid or expired',$error);
  $this->assertStringNotContainsString('private-fixture-token',$error);$this->assertStringNotContainsString('buyer-private-data',$error);
  $this->assertSame('FAILED',$event->fresh()->status);
 }
}
