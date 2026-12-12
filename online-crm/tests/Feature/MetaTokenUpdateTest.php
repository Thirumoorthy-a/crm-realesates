<?php
namespace Tests\Feature;
use App\Models\IntegrationAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
class MetaTokenUpdateTest extends TestCase
{
 use RefreshDatabase;
 public function test_token_update_checks_page_and_preserves_secrets_and_settings(): void
 {
  $account=IntegrationAccount::create(['name'=>'Murugan','provider'=>'meta','is_active'=>true,'settings'=>['page_id'=>'109796725545064','inbox_cleared_through_id'=>55],'credentials'=>['app_secret'=>'fixture-secret','verify_token'=>'fixture-verify','page_access_token'=>'old-private-token-value']]);
  $this->actingAs(User::factory()->create(['role'=>'admin']));
  Http::fake(['graph.facebook.com/*'=>Http::sequence()->push(['id'=>'1084954731365482','name'=>'Krishna'])->push(['id'=>'109796725545064','name'=>'Murugan'])]);
  $this->put('/integrations/meta/'.$account->id.'/token',['page_access_token'=>'new-private-token-value'])->assertSessionHasErrors('page_access_token');
  $this->assertSame('old-private-token-value',$account->fresh()->credentials['page_access_token']);
  $this->put('/integrations/meta/'.$account->id.'/token',['page_access_token'=>'new-private-token-value'])->assertSessionHasNoErrors()->assertRedirect('/integrations');
  $account->refresh();$this->assertSame('new-private-token-value',$account->credentials['page_access_token']);$this->assertSame('fixture-secret',$account->credentials['app_secret']);$this->assertSame(55,$account->settings['inbox_cleared_through_id']);
  $this->get('/integrations')->assertOk()->assertDontSee('new-private-token-value');
  $this->actingAs(User::factory()->create())->put('/integrations/meta/'.$account->id.'/token',['page_access_token'=>'new-private-token-value'])->assertForbidden();
 }
}
