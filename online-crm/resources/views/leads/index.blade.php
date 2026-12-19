@extends('layouts.app')

@section('title', 'Leads')
@section('content')
<div class="page-heading lead-page-heading">
    <div><p class="eyebrow">Sales workspace</p><h1>Leads Management</h1><p class="muted">Capture, track and convert your real estate leads.</p>@can('assign-leads')<a href="{{ route('leads.bulk') }}">Bulk assignment &rarr;</a>@endcan</div>
    <button type="button" data-lead-dialog-open>+ Add a Lead</button>
</div>
<div class="lead-metrics" aria-label="Lead summary">
    <div class="lead-metric"><span class="metric-icon blue" data-lucide="users"></span><div><span>Total Leads</span><strong>{{ number_format((int) $counts->total) }}</strong></div></div>
    <div class="lead-metric"><span class="metric-icon green" data-lucide="user-plus"></span><div><span>New Leads</span><strong>{{ number_format((int) $counts->new_count) }}</strong></div></div>
    <div class="lead-metric"><span class="metric-icon amber" data-lucide="calendar-clock"></span><div><span>Pending Follow-ups</span><strong>{{ number_format($pendingFollowups) }}</strong></div></div>
    <div class="lead-metric"><span class="metric-icon purple" data-lucide="badge-check"></span><div><span>Converted Leads</span><strong>{{ number_format((int) $counts->converted_count) }}</strong></div></div>
</div>
@if($assignmentSummary)
<div class="lead-metrics" aria-label="Today's lead assignments">
@foreach(['ad_leads_today' => 'Ad leads received today', 'ad_assigned_today' => 'Ad leads assigned today', 'automatic_today' => 'Auto-assigned today', 'manual_today' => 'Manually assigned today', 'unassigned' => 'Awaiting assignment'] as $key => $label)
<div class="lead-metric"><div><span>{{ $label }}</span><strong>{{ number_format($assignmentSummary[$key]) }}</strong>@if($key === 'unassigned')<a href="{{ route('leads.index', ['unassigned' => 1]) }}">Assign now</a>@endif</div></div>
@endforeach
</div><p class="muted">Assignment totals count leads in their latest assignment, using {{ $assignmentSummary['timezone'] }}. Awaiting assignment includes older leads.</p>
@endif
<dialog class="lead-dialog" id="new-lead-dialog" aria-labelledby="new-lead-title">
<div class="dialog-heading"><h2 id="new-lead-title">Add a lead</h2><button type="button" class="dialog-close" data-lead-dialog-close aria-label="Close">&times;</button></div>
<div class="lead-create-panel" id="new-lead">
    <form method="post" action="{{ route('leads.store') }}" class="lead-form">
        @csrf
        <label>Name
            <input name="name" maxlength="150" value="{{ old('name') }}">
        </label>
        <label>Phone
            <input type="tel" name="phone" maxlength="40" value="{{ old('phone') }}">
        </label>
        <label>Email
            <input type="email" name="email" maxlength="254" value="{{ old('email') }}">
        </label>
        <label>Lead source
            <select name="source" required>
                <option value="">Choose source</option>
                @foreach ($sources as $source)
                    <option value="{{ $source }}" @selected(old('source') === $source)>{{ $source }}</option>
                @endforeach
            </select>
        </label>
        <label>Campaign
            <input name="campaign" maxlength="200" value="{{ old('campaign') }}">
        </label>
        @if (auth()->user()->isAdmin())
            <label>Assign to team member
                <select name="assignee_id" required>
                    <option value="">Choose member</option>
                    @foreach ($members as $member)
                        @if($member->team?->is_active)
                        <option value="{{ $member->id }}" @selected((string) old('assignee_id') === (string) $member->id)>{{ $member->team?->name ?? 'No team' }} - {{ $member->name }}</option>
                        @endif
                    @endforeach
                </select>
            </label>
        @else
            <p class="muted">New leads are assigned to you ({{ auth()->user()->team?->name ?? 'no team' }}).</p>
        @endif
        <label>Interested project<select name="project_id"><option value="">No project selected</option>@foreach($projects as $project)<option value="{{ $project->id }}">{{ $project->name }}</option>@endforeach</select></label><label>Walk-in visit time (optional)<input type="datetime-local" name="visited_at"></label><label>Referrer name (required for Referral)<input name="referrer_name" maxlength="150"></label><label>Referrer phone<input name="referrer_phone" maxlength="40"></label><label>Referral remarks<input name="referral_remarks" maxlength="3000"></label><label class="wide">Requirement / notes
            <textarea name="inquiry" rows="2" maxlength="5000">{{ old('inquiry') }}</textarea>
        </label>
        <div class="wide"><button type="submit">Save lead</button></div>
    </form>
</div></dialog>
@if($errors->any() && !old('assignment_lead_id'))<script>document.addEventListener("DOMContentLoaded", () => document.getElementById("new-lead-dialog").showModal());</script>@endif

<section class="panel lead-list-panel">
    <div class="section-heading">
        <h2>Lead list</h2>
        <form method="get" action="{{ route('leads.index') }}" class="filters">
            <input name="q" placeholder="Search name, phone, email..." value="{{ $filters['q'] ?? '' }}" aria-label="Search leads">
            <select name="source" aria-label="Filter by source">
                <option value="">All sources</option>
                @foreach ($sources as $source)<option value="{{ $source }}" @selected(($filters['source'] ?? '') === $source)>{{ $source }}</option>@endforeach
            </select>
            <select name="status" aria-label="Filter by status">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $status }}</option>@endforeach
            </select>
            @if (auth()->user()->isAdmin())
                <select name="team_id" aria-label="Filter by team">
                    <option value="">All teams</option>
                    @foreach ($teams as $team)<option value="{{ $team->id }}" @selected((string) ($filters['team_id'] ?? '') === (string) $team->id)>{{ $team->name }}</option>@endforeach
                </select>
                <select name="assignee_id" aria-label="Filter by team member">
                    <option value="">All members</option>
                    @foreach ($members as $member)<option value="{{ $member->id }}" @selected((string) ($filters['assignee_id'] ?? '') === (string) $member->id)>{{ $member->name }}</option>@endforeach
                </select>
            @endif
            <select name="project_id" aria-label="Filter by project"><option value="">All projects</option>@foreach($projects as $project)<option value="{{ $project->id }}" @selected((string) ($filters['project_id'] ?? '') === (string) $project->id)>{{ $project->name }}</option>@endforeach</select>
            @if($assignmentSummary)<select name="unassigned" aria-label="Filter assignment"><option value="">All assignments</option><option value="1" @selected(!empty($filters['unassigned']))>Awaiting assignment</option></select>@endif
            <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" aria-label="From date"><input type="date" name="to" value="{{ $filters['to'] ?? '' }}" aria-label="To date">
            <select name="per_page" aria-label="Records per page">@foreach([10,25,50,100] as $size)<option value="{{ $size }}" @selected((int) ($filters['per_page'] ?? 25) === $size)>{{ $size }} per page</option>@endforeach</select>
            <button type="submit">Apply filters</button><a class="filter-reset" href="{{ route('leads.index') }}">Reset</a>
        </form>
    </div>
    <div class="table-wrap">
        <table class="crm-lead-table">
            <thead><tr><th>#</th><th>Lead</th><th>Contact</th><th>Source</th><th>Page name</th><th>Instant Form name</th><th>Ad / project</th><th>Assigned to</th><th>Campaign / inquiry</th><th>Status</th><th>Added</th><th>Actions</th></tr></thead>
            <tbody>
            @forelse ($leads as $lead)
                <tr>
                    <td>{{ $leads->firstItem() + $loop->index }}</td>
                    <td><strong>{{ $lead->name !== '' ? $lead->name : 'Unnamed lead' }}</strong>
                    @if($lead->enquiries_count > 1 || ($lead->customer?->leads_count ?? 0) > 1)
                        <br><span class="status-badge" style="background:#fff7ed;color:#9a3412;border:1px solid #fdba74" title="This customer has multiple enquiries or leads in your accessible records.">&#9888; Repeat customer</span>
                        <br><small class="muted">{{ $lead->enquiries_count }} enquiries on this lead
                        @if(($lead->customer?->leads_count ?? 0) > 1)
                            &middot; {{ $lead->customer->leads_count }} customer leads
                        @endif
                        </small><br><a href="{{ route('leads.show', $lead) }}#enquiry-history">View all enquiries</a>
                    @endif
                    </td>
                    <td class="lead-contact">{{ $lead->phone }}<br><span class="muted">{{ $lead->email }}</span></td>
                    <td class="lead-source">{{ $lead->source }}</td>
                    @php($origin = \App\Services\LeadAssignmentInbox::origin($lead))
                    @php($meta = ['meta_page_name' => $origin['page_name'], 'meta_page_id' => $origin['page_id'], 'meta_form_name' => $origin['form_name'], 'meta_form_id' => $origin['form_id']])
                    <td>{{ $meta['meta_page_name'] ?? (isset($meta['meta_page_id']) ? 'Page #'.$meta['meta_page_id'] : '—') }}</td>
                    <td>{{ $meta['meta_form_name'] ?? (isset($meta['meta_form_id']) ? 'Form #'.$meta['meta_form_id'] : '—') }}</td>
                    <td style="min-width:180px;overflow-wrap:anywhere">{{ $origin['project'] ?? $origin['campaign'] ?: 'Project not recorded' }}@if($origin['ad_headline'])<br>{{ $origin['ad_headline'] }}@endif @if($origin['ad_id'])<br><small>Ad ID: {{ $origin['ad_id'] }}</small>@endif</td>
                    <td style="min-width:200px">{{ $lead->team?->name ?? 'Unassigned' }}<br>@if($lead->assigned_user_id)<span class="assignment-owner">Assigned to: {{ $lead->assignee?->name ?? 'Employee' }}</span>@else<span class="assignment-waiting">Awaiting assignment</span>@endif
                    @if($lead->assigned_user_id)<br><small class="assignment-method">{{ match(\App\Services\LeadAssignmentInbox::mode($lead)) { 'automatic' => 'Automatically assigned', 'manual' => 'Manually assigned', default => 'Assigned' } }}</small>
                    @elseif($assignmentSummary)
                    <form method="post" action="{{ route('leads.quick-assign', $lead) }}" class="stack-form" data-quick-assign="{{ $lead->id }}">
                    @csrf<input type="hidden" name="assignment_lead_id" value="{{ $lead->id }}"><input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <label class="sr-only" for="assign-{{ $lead->id }}">Assign {{ $lead->name }} to employee</label>
                    <select id="assign-{{ $lead->id }}" name="assigned_user_id" required><option value="">Choose employee</option>@foreach($members as $member)<option value="{{ $member->id }}" @disabled($member->assignmentUnavailableReason())>{{ $member->assignmentLabel() }}</option> @endforeach</select><button type="submit" class="assignment-action">Assign</button></form>
                    @endif
                    </td>
                    <td style="min-width:200px;max-width:320px;overflow-wrap:anywhere">{{ \Illuminate\Support\Str::limit($lead->campaign, 100) }}<br><span class="muted">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $lead->inquiry ?? ''), 160) }}</span><br><a href="{{ route('leads.show', $lead) }}">View lead &rarr;</a></td>
                    <td>
                        @can('update', $lead)<form method="post" action="{{ route('leads.status', $lead) }}" class="inline-status-form">
                            @csrf @method('PATCH')
                            <label class="sr-only" for="status-{{ $lead->id }}">Status for <a href="{{ route('leads.show', $lead) }}">{{ $lead->name ?: $lead->lead_number }}</a></label>
                            <select id="status-{{ $lead->id }}" name="status">
                                @foreach ($statuses as $status)<option value="{{ $status }}" @selected($lead->status === $status)>{{ $status }}</option>@endforeach
                            </select>
                            <button class="secondary small-button status-submit" type="submit">Save</button>
                        </form>@else<span class="status-badge">{{ $lead->status }}</span>@endcan
                    </td>
                    <td>{{ $lead->created_at->format('d M Y, H:i') }}</td>
                    <td><details class="lead-actions"><summary aria-label="Actions for {{ $lead->name ?: 'lead' }}">&ctdot;</summary><div><a href="{{ route('leads.show', $lead) }}">View lead</a>@if($lead->phone)<a href="tel:{{ $lead->phone }}">Call customer</a>@php($whatsappNumber = preg_replace('/\D+/', '', $lead->phone))@if($whatsappNumber)<a href="https://wa.me/{{ $whatsappNumber }}" target="_blank" rel="noopener noreferrer">Open WhatsApp</a>@endif @endif</div></details></td>
                </tr>
            @empty
                <tr><td colspan="12" class="empty">No leads found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="lead-pagination"><span>{{ number_format($leads->total()) }} records</span>{{ $leads->links('pagination::simple-default') }}</div>
</section>
@endsection
