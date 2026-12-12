<?php

namespace App\Console\Commands;

use App\Models\IntegrationAccount;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateWebsiteIntegration extends Command
{
    protected $signature = 'crm:website-integration';

    protected $description = 'Create a website lead endpoint with a generated API token';

    public function handle(): int
    {
        $name = trim((string) $this->ask('Website name'));
        $email = trim((string) $this->ask('Assigned executive email'));
        $user = User::where('email', $email)->whereIn('role', ['member', 'sales_executive', 'team_leader', 'sales_manager'])->where('is_active', true)->first();
        if (! $name || strlen($name) > 150 || ! $user?->team?->is_active) {
            $this->error('Enter a website name and an active executive in an active team.');

            return self::FAILURE;
        }
        $origin = trim((string) $this->ask('Allowed origin (for example https://example.com; leave empty for server-to-server only)'));
        if ($origin && ! filter_var($origin, FILTER_VALIDATE_URL)) {
            $this->error('Invalid origin.');

            return self::FAILURE;
        }
        $token = Str::random(64);
        $account = IntegrationAccount::create(['name' => $name, 'provider' => 'website', 'assigned_user_id' => $user->id, 'is_active' => true, 'status' => 'CONFIGURED_UNTESTED', 'credentials' => ['token_hash' => hash('sha256', $token)], 'settings' => ['allowed_origins' => $origin ? [$origin] : []]]);
        $this->info('Endpoint: '.url('/webhooks/website/'.$account->id));
        $this->line('Bearer token (store securely; shown once): '.$token);
        $this->warn('Use this token on your backend server. Do not embed it in public JavaScript.');

        return self::SUCCESS;
    }
}
