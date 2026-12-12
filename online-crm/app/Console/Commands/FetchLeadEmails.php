<?php

namespace App\Console\Commands;

use App\Jobs\ProcessIntegrationEvent;
use App\Models\IntegrationAccount;
use App\Models\IntegrationEvent;
use App\Services\LeadEmailParser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;
use Webklex\PHPIMAP\ClientManager;

class FetchLeadEmails extends Command
{
    protected $signature = 'crm:fetch-lead-emails';

    protected $description = 'Read supported property portal notification emails from configured mailboxes';

    public function handle(LeadEmailParser $parser): int
    {
        foreach (IntegrationAccount::where('provider', 'email')->where('is_active', true)->get() as $account) {
            $credentials = $account->credentials;
            $lock = Cache::lock('mailbox-fetch:'.hash('sha256', strtolower(($credentials['host'] ?? '').'|'.($credentials['username'] ?? ''))), 1800);
            if (! $lock->get()) {
                $this->info('Mailbox fetch already running; skipped overlapping run.');
                continue;
            }
            try {
                $created = $this->fetch($account, $parser);
                $account->update(['status' => 'RECEIVING']);
                $this->info("{$account->name}: {$created} new lead email(s).");
            } catch (Throwable $e) {
                $account->update(['status' => 'ERROR', 'settings' => array_replace($account->fresh()->settings ?? [], ['mail_check' => ['checked_at' => now()->toIso8601String(), 'result' => 'Mailbox read failed. Check the latest server log.']])]);
                $this->error("{$account->name}: could not read mailbox.");
                report($e);
            } finally {
                $lock->release();
            }
        }

        return self::SUCCESS;
    }

    private function fetch(IntegrationAccount $account, LeadEmailParser $parser): int
    {
        $c = $account->credentials;
        $client = (new ClientManager)->make([
            'host' => $c['host'], 'port' => $c['port'], 'encryption' => $c['port'] == 143 ? 'starttls' : 'ssl',
            'validate_cert' => true, 'username' => $c['username'], 'password' => $c['password'], 'protocol' => 'imap', 'timeout' => 20,
        ]);
        try {
        $client->connect();
        $folder = $client->getFolder($account->settings['mailbox'] ?? 'INBOX');
        if (! $folder) {
            throw new \RuntimeException('Configured mailbox folder was not found.');
        }
        $created = 0;
        $stats = ['checked_at' => now()->toIso8601String(), 'matched' => 0, 'unsupported' => 0, 'unsupported_domains' => [], 'no_phone' => 0, 'duplicates' => 0, 'queued' => 0];
        // Filter on the IMAP server before limiting, so unrelated unread mail
        // cannot repeatedly occupy the entire batch and hide portal enquiries.
        foreach ($parser->senderDomains() as $domain) {
            foreach ($folder->query()->unseen()->whereFrom($domain)->leaveUnread()->limit(10)->get() as $message) {
                $stats['matched']++;
                $from = (string) ($message->getFrom()->first()->mail ?? '');
                $source = $parser->sourceFor($from);
                if (! $source) {
                    $stats['unsupported']++;
                    // IMAP FROM searches can match display names as well as addresses.
                    // Record domains only, never message bodies or buyer addresses.
                    $senderDomain = strtolower(substr(strrchr($from, '@') ?: '', 1));
                    $senderDomain = preg_match('/^[a-z0-9.-]+$/D', $senderDomain) ? $senderDomain : '(missing or invalid sender)';
                    $stats['unsupported_domains'][$senderDomain] = ($stats['unsupported_domains'][$senderDomain] ?? 0) + 1;
                    continue;
                }
                $body = (string) ($message->getHTMLBody() ?: $message->getTextBody());
                $lead = $parser->parse((string) $message->getSubject(), $body, $from);
                $externalId = substr(hash('sha256', (string) $message->getMessageId().$from), 0, 64);
                if ($lead) {
                    $event = IntegrationEvent::firstOrCreate(
                        ['integration_account_id' => $account->id, 'external_id' => $externalId],
                        ['payload' => $lead + ['external_id' => $externalId, 'source' => $source]]
                    );
                    if ($event->wasRecentlyCreated) {
                        ProcessIntegrationEvent::dispatch($event->id);
                        $created++;
                        $stats['queued']++;
                    } else {
                        $stats['duplicates']++;
                    }
                } else {
                    $stats['no_phone']++;
                }
                $message->setFlag('Seen');
            }
        }
        $stats['result'] = $stats['matched'] === 0 ? 'No unread portal emails found in this mailbox folder.' : 'Mailbox scan completed.';
        $account->update(['settings' => array_replace($account->fresh()->settings ?? [], ['mail_check' => $stats])]);

        return $created;
        } finally {
            try {
                $client->disconnect();
            } catch (Throwable) {
                // Cleanup must not hide the original mailbox error.
            }
        }
    }
}
