<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Lead Inbox') - {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/adminlte/adminlte.min.css') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('crm.css') }}?v={{ filemtime(public_path('crm.css')) }}">
    <link rel="stylesheet" href="{{ asset('crm-workspace.css') }}?v={{ filemtime(public_path('crm-workspace.css')) }}">
    <link rel="stylesheet" href="{{ asset('crm-corporate.css') }}?v={{ filemtime(public_path('crm-corporate.css')) }}">
    @livewireStyles
</head>
@php
    $companyBranding = \App\Models\Company::find(1);
@endphp
<body class="@auth layout-fixed sidebar-expand-lg @else crm-guest @endauth">
<div class="app-wrapper">
    @auth
    <header class="app-header navbar navbar-expand bg-body">
        <div class="container-fluid">
            <button class="sidebar-toggle" type="button" data-lte-toggle="sidebar" aria-label="Toggle sidebar" aria-controls="crm-sidebar">&#9776;</button>
            <span class="header-title">@yield('title', 'Lead Inbox')</span><livewire:lead-search />
            <a class="notification-link" href="{{ route('notifications.index') }}" aria-label="Notifications">&#128276; <span>{{ auth()->user()->unreadNotifications()->count() }}</span></a><details class="profile-menu"><summary class="header-user" aria-label="Account menu"><span class="user-avatar" aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span><span>{{ auth()->user()->name }}<small>{{ auth()->user()->isAdmin() ? 'Administrator' : 'Team member' }}</small></span></summary><div class="profile-menu-content"><a href="{{ route('profile.edit') }}">My profile</a><a href="{{ route('password.edit') }}">Change password</a><form method="post" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form></div></details>
        </div>
    </header>
    <aside class="app-sidebar bg-dark shadow" data-bs-theme="dark" id="crm-sidebar">
        <div class="sidebar-brand"><a href="{{ route('leads.index') }}" class="brand-link"><span class="brand-mark" aria-hidden="true">@if($companyBranding?->logo_path)<img src="{{ route('branding.logo') }}" alt="">@else RE @endif</span><span class="brand-text">{{ $companyBranding?->name ?? 'Real Estate CRM' }}</span></a></div>
        <div class="sidebar-wrapper">
            <div class="sidebar-caption">WORKSPACE</div>
            @php
                $mainMenu = [
                    ['dashboard', 'Dashboard', 'layout-dashboard'],
                    ['leads.index', 'Leads', 'contact-round'],
                    ['calendar.index', 'Calendar', 'calendar-days'],
                    ['followups.index', 'Follow-ups', 'calendar-clock'],
                    ['visits.index', 'Site visits', 'map-pin'],
                    ['customers.index', 'Customers', 'users'],
                    ['visitors.index', 'Visitors', 'user-round-check'],
                    ['imports.create', 'Import leads', 'upload'],
                    ['bookings.index', 'Bookings', 'book-open-check'],
                ];
                $otherMenu = [
                    ['inventory.index', 'Plot inventory', 'grid-2x2'],
                    ['reports.index', 'Reports', 'chart-no-axes-combined'],
                    ['teams.index', 'Company tree', 'network'],
                    ['profile.edit', 'My profile', 'user-round'],
                    ['password.edit', 'Password', 'key-round'],
                    ['projects.index', 'Projects', 'building-2'],
                ];
            @endphp
            <nav aria-label="Main navigation">
                <ul class="nav sidebar-menu flex-column" role="list">
                    @foreach ($mainMenu as [$route, $label, $icon])
                        @if (auth()->user()->role !== 'receptionist' || !in_array($route, ['calendar.index', 'followups.index', 'visits.index']))
                            @include('layouts.sidebar-link', ['route' => $route, 'label' => $label, 'icon' => $icon])
                        @endif
                    @endforeach
                    @can('manage-staff')
                        @include('layouts.sidebar-link', ['route' => 'employees.index', 'label' => 'Employees', 'icon' => 'users'])
                    @endcan
                </ul>
            </nav>
            <details class="sidebar-other" @if(request()->routeIs('reports.calls')) open @endif>
                <summary><span aria-hidden="true">&#9742;</span> <span>Call reports</span><span class="sidebar-other-arrow" aria-hidden="true">&#8250;</span></summary>
                <nav aria-label="Call reports"><ul class="nav sidebar-menu flex-column" role="list">
                    @foreach(['daily' => 'Day wise', 'hourly' => 'Hourly wise', 'monthly' => 'Monthly wise'] as $reportPeriod => $reportLabel)
                    <li class="nav-item"><a class="nav-link {{ request()->routeIs('reports.calls') && request('period', 'hourly') === $reportPeriod ? 'active' : '' }}" href="{{ route('reports.calls', ['period' => $reportPeriod]) }}"><span class="nav-icon" aria-hidden="true">&#8226;</span><p>{{ $reportLabel }}</p></a></li>
                    @endforeach
                </ul></nav>
            </details>
            <details class="sidebar-other">
                <summary><span aria-hidden="true">&#9881;</span> <span>Other settings</span><span class="sidebar-other-arrow" aria-hidden="true">&#8250;</span></summary>
                <nav aria-label="Other settings">
                    <ul class="nav sidebar-menu flex-column" role="list">
                        @foreach ($otherMenu as [$route, $label, $icon])
                            @if (($route !== 'teams.index' || auth()->user()->can('manage-team')) && (auth()->user()->role !== 'receptionist' || $route !== 'reports.index'))
                                @include('layouts.sidebar-link', ['route' => $route, 'label' => $label, 'icon' => $icon])
                            @endif
                        @endforeach
                    </ul>
                </nav>
            </details>
            @can('manage-permissions')<nav aria-label="Access controls"><a class="nav-link" href="{{ route('permissions.index') }}">Roles &amp; permissions</a></nav>@endcan
            @can('manage-company')
            <div class="sidebar-caption">ADMINISTRATION</div>
            <nav aria-label="Administration"><ul class="nav sidebar-menu flex-column"><li class="nav-item"><a class="nav-link {{ request()->routeIs('whatsapp.*') ? 'active' : '' }}" href="{{ route('whatsapp.index') }}"><span class="nav-icon" aria-hidden="true">&#x2709;</span><p>WhatsApp lead connection</p></a></li><li class="nav-item"><a class="nav-link" href="{{ route('integrations.index') }}"><span class="nav-icon" aria-hidden="true">&#x2699;</span><p>Integrations</p></a></li><li class="nav-item"><a class="nav-link {{ request()->routeIs('company.*') ? 'active' : '' }}" href="{{ route('company.index') }}"><span class="nav-icon" aria-hidden="true">&#x2699;</span><p>Company</p></a></li><li class="nav-item"><a class="nav-link {{ request()->routeIs('audit.*') ? 'active' : '' }}" href="{{ route('audit.index') }}"><span class="nav-icon" aria-hidden="true">&#x2699;</span><p>Audit history</p></a></li></ul></nav>
            @endcan
            <div class="sidebar-account"><span class="sidebar-caption">ACCOUNT</span><p>{{ auth()->user()->email }}</p><form method="post" action="{{ route('logout') }}">@csrf<button class="signout-button" type="submit">Sign out &rarr;</button></form></div>
        </div>
    </aside>
    @else
    <header class="guest-header"><a class="brand" href="{{ route('login') }}">Real Estate CRM</a></header>
    @endauth
    <main class="app-main">
        <div class="app-content"><div class="crm-content">
            @if (session('notice'))<p class="notice success" role="status">{{ session('notice') }}</p>@endif
            @if ($errors->any())
                <section class="notice error" role="alert"><strong>Please check the following:</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>
            @endif
            @yield('content')
        </div></div>
    </main>
    @auth<footer class="app-footer"><span>Real Estate CRM</span><span class="float-end">Your sales workspace</span></footer>@endauth
</div>
<script src="{{ asset('vendor/adminlte/adminlte.min.js') }}" defer></script>
<script src="{{ asset('crm-responsive.js') }}?v={{ filemtime(public_path('crm-responsive.js')) }}" defer></script>
@livewireScripts
<script src="{{ asset('crm-workspace.js') }}?v={{ filemtime(public_path('crm-workspace.js')) }}" defer></script>
</body>
</html>
