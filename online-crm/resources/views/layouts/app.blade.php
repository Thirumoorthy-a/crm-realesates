<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Lead Inbox') - {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/adminlte/adminlte.min.css') }}">
    @vite('resources/css/app.css')
    <link rel="stylesheet" href="{{ asset('crm.css') }}?v={{ filemtime(public_path('crm.css')) }}">
    <link rel="stylesheet" href="{{ asset('crm-workspace.css') }}?v={{ filemtime(public_path('crm-workspace.css')) }}">
    @livewireStyles
</head>
@php($companyBranding = \App\Models\Company::find(1))
<body class="@auth layout-fixed sidebar-expand-lg @else crm-guest @endauth">
<div class="app-wrapper">
    @auth
    <header class="app-header navbar navbar-expand bg-body">
        <div class="container-fluid">
            <button class="sidebar-toggle" type="button" data-lte-toggle="sidebar" aria-label="Toggle sidebar" aria-controls="crm-sidebar">&#9776;</button>
            <span class="header-title">@yield('title', 'Lead Inbox')</span><livewire:lead-search />
            <a class="notification-link" href="{{ route('notifications.index') }}" aria-label="Notifications">&#128276; <span>{{ auth()->user()->unreadNotifications()->count() }}</span></a><div class="header-user"><span class="user-avatar" aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span><span>{{ auth()->user()->name }}<small>{{ auth()->user()->isAdmin() ? 'Administrator' : 'Team member' }}</small></span></div>
        </div>
    </header>
    <aside class="app-sidebar bg-dark shadow" data-bs-theme="dark" id="crm-sidebar">
        <div class="sidebar-brand"><a href="{{ route('leads.index') }}" class="brand-link"><span class="brand-mark" aria-hidden="true">@if($companyBranding?->logo_path)<img src="{{ route('branding.logo') }}" alt="">@else RE @endif</span><span class="brand-text">{{ $companyBranding?->name ?? 'Real Estate CRM' }}</span></a></div>
        <div class="sidebar-wrapper">
            <div class="sidebar-caption">WORKSPACE</div>
            <nav aria-label="Main navigation">
                <ul class="nav sidebar-menu flex-column" role="list">
                    @foreach ([['dashboard', 'Dashboard', '?'], ['customers.index', 'Customers', 'C'], ['projects.index', 'Projects', '?'], ['leads.index', 'Leads', '▤'], ['imports.create', 'Import leads', '↑'], ['visitors.index', 'Visitors', 'V'], ['calendar.index', 'Calendar', 'D'], ['followups.index', 'Follow-ups', '?'], ['visits.index', 'Site visits', '?'], ['inventory.index', 'Plot inventory', '?'], ['bookings.index', 'Bookings', '?'], ['reports.index', 'Reports', '▥'], ['teams.index', 'Company tree', '♙'], ['profile.edit', 'My profile', '?'], ['password.edit', 'Password', '⚿']] as [$route, $label, $icon])
                        @if (($route !== 'teams.index' || auth()->user()->can('manage-team')) && (auth()->user()->role !== 'receptionist' || !in_array($route,['calendar.index','followups.index','visits.index','reports.index','whatsapp.index'])))
                        <li class="nav-item"><a href="{{ route($route) }}" class="nav-link {{ request()->routeIs($route) ? 'active' : '' }}" @if(request()->routeIs($route)) aria-current="page" @endif><span class="nav-icon" aria-hidden="true">{!! match ($route) { 'dashboard' => '&#x25C8;', 'whatsapp.index' => '&#x2709;', 'projects.index' => '&#x2302;', 'leads.index' => '&#x25A4;', 'imports.create' => '&#x2191;', 'followups.index' => '&#x25F7;', 'visits.index' => '&#x2316;', 'inventory.index' => '&#x25A6;', 'bookings.index' => '&#x25A3;', 'reports.index' => '&#x25A5;', 'teams.index' => '&#x2659;', 'profile.edit' => '&#x2659;', default => '&#x26BF;' } !!}</span><p>{{ $label }}</p></a></li>
                        @endif
                    @endforeach
                </ul>
            </nav>
            @can('manage-permissions')<nav aria-label="Access controls"><a class="nav-link" href="{{ route('permissions.index') }}">Roles &amp; permissions</a></nav>@endcan
            @can('manage-staff')<nav aria-label="Employee administration"><ul class="nav sidebar-menu flex-column"><li class="nav-item"><a class="nav-link" href="{{ route('employees.index') }}"><span class="nav-icon" aria-hidden="true">&#x2659;</span><p>Employees</p></a></li></ul></nav>@endcan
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
