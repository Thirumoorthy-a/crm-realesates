<?php
namespace Tests\Feature;
use App\Models\IntegrationAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;
class MailboxLockTest extends TestCase
{
 use RefreshDatabase;
 public function test_overlapping_fetch_is_skipped_without_connecting_or_changing_status(): void
 {
  config(['cache.default'=>'array']);
  $account=IntegrationAccount::create(['provider'=>'email','name'=>'Mailbox','is_active'=>true,'status'=>'RECEIVING','credentials'=>['host'=>'imap.gmail.com','username'=>'fixture@example.test','password'=>'fixture'],'settings'=>['mailbox'=>'INBOX']]);
  $lock=Cache::lock('mailbox-fetch:'.hash('sha256','imap.gmail.com|fixture@example.test'),1800);$this->assertTrue($lock->get());
  try {$this->artisan('crm:fetch-lead-emails')->expectsOutput('Mailbox fetch already running; skipped overlapping run.')->assertSuccessful();$this->assertSame('RECEIVING',$account->fresh()->status);} finally {$lock->release();}
 }
}
