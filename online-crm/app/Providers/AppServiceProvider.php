<?php

namespace App\Providers;

use App\Http\Middleware\EnsureActiveUser;
use App\Models\Lead;
use App\Models\User;
use App\Observers\LeadObserver;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Livewire::addPersistentMiddleware([EnsureActiveUser::class]);
        Lead::observe(LeadObserver::class);
        \App\Models\FollowupTask::observe(\App\Observers\MobileScheduleObserver::class);
        \App\Models\SiteVisit::observe(\App\Observers\MobileScheduleObserver::class);
        Gate::define('manage-company', fn (User $user): bool => $user->hasPermission('company.manage'));
        Gate::define('manage-team', fn (User $user): bool => $user->hasPermission('team.manage'));
        Gate::define('manage-staff', fn (User $user): bool => $user->hasPermission('staff.manage'));
        Gate::define('assign-leads', fn (User $user): bool => $user->hasPermission('lead.assign'));
        Gate::define('manage-permissions', fn (User $user): bool => $user->is_active && $user->role === 'super_admin');
    }
}
