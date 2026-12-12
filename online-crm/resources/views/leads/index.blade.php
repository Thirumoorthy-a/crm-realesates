@extends('layouts.app')

@section('title', 'Leads')
@section('content')
<style>
.crm-lead-table{min-width:1200px}.crm-lead-table td{vertical-align:top;overflow-wrap:anywhere}.crm-lead-table td:nth-child(1){min-width:150px}.crm-lead-table td:nth-child(2){min-width:160px;max-width:200px}.crm-lead-table td:nth-child(8){min-width:110px}.crm-lead-table td:nth-child(8) select{min-width:100px}.crm-lead-table td:nth-child(9){min-width:110px}
</style>
<div class="page-heading">
    <div>
        <p class="eyebrow">{{ auth()->user()->isAdmin() ? 'Company lead inbox' : 'Your assigned leads' }}</p>
        <h1>Leads</h1>@can('assign-leads')<a href="{{ route('leads.bulk') }}">Bulk assignment &rarr;</a>@endcan
        <p class="muted">{{ number_format((int) $counts->total) }} total · {{ number_format((int) $counts->new_count) }} new</p>
    </div>
    <button type="button" data-open-panel="new-lead">+ Add lead</button>
</div>

<details class="panel lead-create-panel" id="new-lead" @if($errors->any()) open @endif>
    <summary>Add a lead</summary>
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
</details>

<section class="panel">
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
            <button type="submit" class="secondary">Search</button>
        </form>
    </div>
    <div class="table-wrap">
        <table class="crm-lead-table">
            <thead><tr><th>Lead</th><th>Contact</th><th>Source</th><th>Page name</th><th>Instant Form name</th><th>Assigned to</th><th>Campaign / inquiry</th><th>Status</th><th>Added</th></tr></thead>
            <tbody>
            @forelse ($leads as $lead)
                <tr>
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
                    <td>{{ $lead->phone }}<br><span class="muted">{{ $lead->email }}</span></td>
                    <td>{{ $lead->source }}</td>
                    @php($meta = $lead->latestMetaEnquiry?->metadata ?? [])
                    <td>{{ $meta['meta_page_name'] ?? (isset($meta['meta_page_id']) ? 'Page #'.$meta['meta_page_id'] : '—') }}</td>
                    <td>{{ $meta['meta_form_name'] ?? (isset($meta['meta_form_id']) ? 'Form #'.$meta['meta_form_id'] : '—') }}</td>
                    <td>{{ $lead->team?->name ?? 'Unassigned' }}<br><span class="muted">{{ $lead->assignee?->name ?? 'Unassigned' }}</span></td>
                    <td style="min-width:200px;max-width:320px;overflow-wrap:anywhere">{{ \Illuminate\Support\Str::limit($lead->campaign, 100) }}<br><span class="muted">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $lead->inquiry ?? ''), 160) }}</span><br><a href="{{ route('leads.show', $lead) }}">View lead &rarr;</a></td>
                    <td>
                        <form method="post" action="{{ route('leads.status', $lead) }}">
                            @csrf @method('PATCH')
                            <label class="sr-only" for="status-{{ $lead->id }}">Status for <a href="{{ route('leads.show', $lead) }}">{{ $lead->name ?: $lead->lead_number }}</a></label>
                            <select id="status-{{ $lead->id }}" name="status">
                                @foreach ($statuses as $status)<option value="{{ $status }}" @selected($lead->status === $status)>{{ $status }}</option>@endforeach
                            </select>
                            <button class="secondary small-button" type="submit">Save</button>
                        </form>
                    </td>
                    <td>{{ $lead->created_at->format('d M Y, H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="empty">No leads found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $leads->links('pagination::simple-default') }}
</section>
@endsection
