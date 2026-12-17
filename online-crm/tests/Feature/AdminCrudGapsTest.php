<?php

namespace Tests\Feature;

use App\Models\IntegrationAccount;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminCrudGapsTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_create_toggle_and_password_change(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => Hash::make('OldPassword-12345')]);
        $team = Team::create(['name' => 'Sales']);
        $this->actingAs($admin);

        $this->post('/teams/members', ['name' => 'Asha', 'email' => 'asha@example.com', 'password' => 'Str0ng-Password!', 'password_confirmation' => 'Str0ng-Password!', 'team_id' => $team->id])->assertSessionHasNoErrors();
        $member = User::where('email', 'asha@example.com')->firstOrFail();
        $this->assertTrue((bool) $member->is_active);
        $this->assertTrue(Hash::check('Str0ng-Password!', $member->password));

        $this->patch('/teams/members/'.$member->id.'/status')->assertSessionHasNoErrors();
        $this->assertFalse((bool) $member->fresh()->is_active);

        $this->put('/password', ['current_password' => 'wrong', 'password' => 'NewPassword-12345', 'password_confirmation' => 'NewPassword-12345'])->assertSessionHasErrors('current_password');
        $this->put('/password', ['current_password' => 'OldPassword-12345', 'password' => 'NewPassword-12345', 'password_confirmation' => 'NewPassword-12345'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('NewPassword-12345', $admin->fresh()->password));
    }

    public function test_integration_forms_store_encrypted_credentials_and_block_non_admins(): void
    {
        $team = Team::create(['name' => 'Sales']);
        $exec = User::factory()->create(['team_id' => $team->id]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($exec)->post('/integrations/meta', [])->assertForbidden();

        $this->actingAs($admin);
        $this->post('/integrations/meta', ['name' => 'Page', 'page_id' => '1234567890', 'app_secret' => str_repeat('s', 20), 'verify_token' => str_repeat('v', 20), 'page_access_token' => str_repeat('t', 30), 'assigned_user_id' => $exec->id])->assertSessionHasNoErrors();
        $this->post('/integrations/email', ['name' => 'Mailbox', 'host' => 'imap.example.com', 'port' => 993, 'username' => 'leads@example.com', 'password' => 'mailbox-app-password', 'assigned_user_id' => $exec->id])->assertSessionHasNoErrors();
        $this->post('/integrations/google-ads', ['name' => 'G', 'google_key' => str_repeat('g', 20), 'assigned_user_id' => $exec->id])->assertSessionHasNoErrors();

        $this->assertSame(3, IntegrationAccount::count());
        $this->assertStringNotContainsString('mailbox-app-password', (string) \DB::table('integration_accounts')->where('provider', 'email')->value('credentials'));
        $this->get('/integrations')->assertOk()->assertDontSee('mailbox-app-password');
    }

    public function test_integrations_page_reports_credentials_encrypted_with_a_different_key_without_changing_them(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = IntegrationAccount::create(['name' => 'Imported mailbox', 'provider' => 'email', 'credentials' => ['username' => 'original@example.test'], 'settings' => []]);
        $foreignCipher = (new \Illuminate\Encryption\Encrypter(random_bytes(32), 'AES-256-CBC'))->encryptString(json_encode(['username' => 'original@example.test']));
        \DB::table('integration_accounts')->where('id', $account->id)->update(['credentials' => $foreignCipher]);

        $this->actingAs($admin)->get('/integrations')->assertOk()
            ->assertSee('Saved credentials cannot be read')
            ->assertDontSee('original@example.test');
        $this->assertSame($foreignCipher, \DB::table('integration_accounts')->where('id', $account->id)->value('credentials'));
    }
}
