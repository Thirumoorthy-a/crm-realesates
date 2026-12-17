@extends('layouts.app')
@section('title', 'Company tree')
@section('content')
<style>
.company-tree{--tree-line:#ddd6fe}.tree-root{background:linear-gradient(120deg,#4f46e5,#9333ea);color:white;border-radius:18px;padding:24px;display:flex;align-items:center;gap:16px}.tree-root h2{color:white;margin:0}.tree-root p{margin:5px 0 0}.tree-avatar{display:grid;place-items:center;flex:0 0 44px;height:44px;border-radius:14px;background:#ede9fe;color:#5b21b6;font-weight:800}.tree-root .tree-avatar{background:#ffffff25;color:white}.tree-branches{margin:0 0 0 24px;padding:20px 0 0 24px;border-left:2px solid var(--tree-line)}.tree-team{position:relative;border:1px solid #e4e4f0;border-radius:16px;background:white;margin:0 0 18px;overflow:visible}.tree-team:before{content:'';position:absolute;left:-26px;top:30px;width:24px;border-top:2px solid var(--tree-line)}.tree-team>summary{padding:18px;cursor:pointer;font-weight:700;color:#3730a3}.tree-count{font-size:12px;background:#f0fdfa;color:#0f766e;padding:5px 10px;border-radius:20px;margin-left:10px}.tree-content{padding:0 18px 18px}.tree-member{display:flex;gap:12px;align-items:center;padding:14px 0;border-top:1px solid #f0edf8;flex-wrap:wrap}.tree-person{flex:1;min-width:160px;overflow-wrap:anywhere}.tree-person p{margin:3px 0;font-size:13px;color:#64748b}.tree-actions{display:flex;gap:12px;align-items:center;flex-wrap:wrap}.tree-actions form{margin:0}.tree-tools{margin:15px 0}.tree-tools>summary{cursor:pointer;color:#6d28d9;font-weight:600}.tree-tools form{padding-top:15px}@media(max-width:600px){.tree-branches{margin-left:10px;padding-left:14px}.tree-team:before{left:-16px;width:14px}.tree-root{padding:18px}.tree-count{display:inline-block;margin-top:5px}}
</style>
<div class="page-heading"><div><p class="eyebrow">People</p><h1>Company, teams &amp; members</h1><p class="muted">Open a team to see its members. Add a team, then add the people who belong to it.</p></div><a href="{{ route('employees.index') }}">Manage member details &rarr;</a></div>
<section class="panel company-tree" aria-label="Company hierarchy">
<div class="tree-root"><span class="tree-avatar" aria-hidden="true">{{ mb_substr($company?->name ?? 'C', 0, 1) }}</span><div><span class="tree-root-label">COMPANY OVERVIEW</span><h2>{{ $company?->name ?? 'Your company' }}</h2><p>{{ $teams->count() }} {{ Str::plural('team', $teams->count()) }} &middot; {{ $members->count() }} {{ Str::plural('person', $members->count()) }} in your view</p></div></div>
<div class="tree-branches">
@forelse($teams as $team)
<details class="tree-team" open><summary>{{ $team->name }} <span class="tree-count">{{ $members->where('team_id',$team->id)->count() }} {{ Str::plural('member', $members->where('team_id',$team->id)->count()) }}</span> @if(!$team->is_active)<span class="status-badge">Inactive</span>@endif</summary>
<div class="tree-content">
<details class="tree-tools"><summary>Edit team</summary><form method="post" action="{{ route('teams.update',$team) }}" class="lead-form">@csrf @method('put')
<input type="hidden" name="branch_id" value="{{ $team->branch_id }}">
<label>Team name<input name="name" value="{{ $team->name }}" maxlength="100" required></label>
<label>Status<select name="is_active"><option value="1" @selected($team->is_active)>Active</option><option value="0" @selected(!$team->is_active)>Inactive</option></select></label><div class="wide"><button>Save team</button></div></form></details>
@forelse($members->where('team_id',$team->id) as $member)
@include('teams.tree-member')
@empty<p class="muted">No members yet. Choose this team in the Add a team member form below.</p>@endforelse
</div></details>
@empty<p class="muted">Your company tree starts here. Add your first team below.</p>@endforelse
@if($members->whereNull('team_id')->isNotEmpty())<details class="tree-team" open><summary>People without a team <span class="tree-count">{{ $members->whereNull('team_id')->count() }}</span></summary><div class="tree-content"><p class="muted">Assign sales staff to a team in member details so they can receive integration leads.</p>@foreach($members->whereNull('team_id') as $member)@include('teams.tree-member')@endforeach</div></details>@endif
</div></section>
<div class="two-column team-create-grid">
<details class="panel team-create" @if($errors->any()) open @endif><summary>Add a team</summary><p class="muted">Create a group for your sales staff.</p><form method="post" action="{{ route('teams.store') }}" class="stack-form">@csrf
<label>Team name<input name="name" maxlength="100" value="{{ old('name') }}" placeholder="For example, Plot Sales" required></label>
@if(!auth()->user()->isAdmin())<input type="hidden" name="branch_id" value="{{ auth()->user()->branchIds()[0] ?? '' }}">@endif
<button>Create team</button></form></details>
<details class="panel team-create" @if($errors->any()) open @endif><summary>Add a team member</summary><p class="muted">Create an account and assign it to a team.</p>
@if(!$teams->contains('is_active', true))<p class="muted">Create an active team first. Then you can add your first member here.</p>
@else<form method="post" action="{{ route('teams.members.store') }}" class="stack-form">@csrf
<label>Name<input name="name" maxlength="150" value="{{ old('name') }}" required></label>
<label>Email<input type="email" name="email" maxlength="254" value="{{ old('email') }}" required></label>
<label>Team<select name="team_id" required><option value="">Choose team</option>@foreach($teams->where('is_active',true) as $team)<option value="{{ $team->id }}" @selected((string)old('team_id') === (string)$team->id)>{{ $team->name }}</option>@endforeach</select></label>
<label>Password (minimum 8 characters)<input type="password" name="password" minlength="8" autocomplete="new-password" required></label>
<label>Confirm password<input type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required></label><button>Create member account</button></form>@endif
</details></div>
@endsection
