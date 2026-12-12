<?php

use App\Models\User;
use App\Services\AuditService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('crm:create-admin', function (): void {
    $name = trim($this->ask('Administrator name'));
    $email = strtolower(trim($this->ask('Administrator email')));
    if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error('Enter a name and a valid email address.');

        return;
    }
    if (User::where('email', $email)->exists()) {
        $this->error('An account already uses that email address.');

        return;
    }

    $password = $this->secret('Password (12 characters minimum)');
    $confirmation = $this->secret('Confirm password');
    if (strlen($password) < 12 || ! hash_equals($password, $confirmation)) {
        $this->error('Passwords must match and contain at least 12 characters.');

        return;
    }

    User::create([
        'name' => $name,
        'email' => $email,
        'password' => Hash::make($password),
        'role' => 'admin',
        'is_active' => true,
    ]);
    $this->info("Administrator account created for {$email}.");
})->purpose('Create an administrator without a default password');

Schedule::command('crm:remind-followups')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('crm:fetch-lead-emails')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('crm:purge-whatsapp')->daily()->withoutOverlapping();
Schedule::command('crm:reassign-inactive')->hourly()->withoutOverlapping();
Schedule::command('crm:remind-visits')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('crm:grant-super-admin {email}', function (): void {
    $user = User::where('email', $this->argument('email'))->where('is_active', true)->first();
    if (! $user) {
        $this->error('Active account not found.');

        return;
    }
    if (! $this->confirm('Grant full Super Admin permissions to '.$user->email.'?', false)) {
        return;
    }
    DB::transaction(function () use ($user) {
        $before = $user->role;
        $user->update(['role' => 'super_admin']);
        app(AuditService::class)->record('user.super_admin_granted', $user, ['before' => $before, 'after' => 'super_admin', 'origin' => 'interactive console']);
    });
    $this->info('Super Admin role granted with audit history.');
})->purpose('Explicitly bootstrap a trusted Super Admin from a server console');
