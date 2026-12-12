@extends('layouts.app')

@section('title', 'Reports')
@section('content')
<div class="page-heading"><div><p class="eyebrow">Lead performance by creation date</p><h1>Reports</h1></div></div>
<p><a href="{{ route('reports.calls') }}">Employee call reports</a> &middot; <a href="{{ route('analytics.index') }}">Sales analytics</a> @can('manage-company')&middot; <a href="{{ route('marketing.index') }}">Marketing performance</a>@endcan</p><section class="panel">
    <form method="get" action="{{ route('reports.index') }}" class="report-filters">
        <label>From<input type="date" name="from" value="{{ $filters['from'] }}" required></label>
        <label>To<input type="date" name="to" value="{{ $filters['to'] }}" required></label>
        <label>Source
            <select name="source"><option value="">All sources</option>
                @foreach ($sources as $source)<option value="{{ $source }}" @selected(($filters['source'] ?? '') === $source)>{{ $source }}</option>@endforeach
            </select>
        </label>
        @if (auth()->user()->isAdmin())
            <label>Team
                <select name="team_id"><option value="">All teams</option>
                    @foreach ($teams as $team)<option value="{{ $team->id }}" @selected((string) ($filters['team_id'] ?? '') === (string) $team->id)>{{ $team->name }}</option>@endforeach
                </select>
            </label>
            <label>Member
                <select name="assignee_id"><option value="">All members</option>
                    @foreach ($members as $member)<option value="{{ $member->id }}" @selected((string) ($filters['assignee_id'] ?? '') === (string) $member->id)>{{ $member->name }}</option>@endforeach
                </select>
            </label>
        @endif
        <label>Project<select name="project_id"><option value="">All projects</option>@foreach($projects as $project)<option value="{{ $project->id }}" @selected((string)($filters['project_id'] ?? '') === (string)$project->id)>{{ $project->name }}</option>@endforeach</select></label><label>Stage<select name="stage"><option value="">All stages</option>@foreach(config('crm.stages') as $stage)<option @selected(($filters['stage'] ?? '') === $stage)>{{ $stage }}</option>@endforeach</select></label><label>Priority<select name="priority"><option value="">All priorities</option>@foreach(['Low','Medium','High','Hot'] as $priority)<option @selected(($filters['priority'] ?? '') === $priority)>{{ $priority }}</option>@endforeach</select></label><label>Campaign<input name="campaign" value="{{ $filters['campaign'] ?? '' }}" maxlength="200"></label><div class="filter-actions">
            <button type="submit">Run report</button>
            <button type="submit" class="secondary" formaction="{{ route('reports.excel') }}">Export Excel</button><button type="submit" class="secondary" formaction="{{ route('reports.export') }}">Export CSV</button>
        </div>
    </form>
</section>

<p class="muted">Lead totals use lead creation date in the selected range. Won means closed won; booked enquiries remain separate.</p><section class="metric-grid" aria-label="Lead totals">
    @foreach (['Total' => $totals->total, 'New' => $totals->new_count, 'Contacted' => $totals->contacted_count, 'Qualified' => $totals->qualified_count, 'Won' => $totals->won_count, 'Lost' => $totals->lost_count] as $label => $value)
        <article class="metric-card"><span>{{ $label }}</span><strong>{{ number_format((int) $value) }}</strong></article>
    @endforeach
</section>

<div class="two-column">
    <section class="panel">
        <h2>Leads by status</h2>
        <div class="table-wrap"><table><thead><tr><th>Status</th><th>Leads</th></tr></thead><tbody>
            @forelse ($byStatus as $row)<tr><td>{{ $row->label }}</td><td>{{ number_format($row->total) }}</td></tr>@empty<tr><td colspan="2" class="empty">No leads in this range.</td></tr>@endforelse
        </tbody></table></div>
    </section>
    <section class="panel">
        <h2>Leads by source</h2>
        <div class="table-wrap"><table><thead><tr><th>Source</th><th>Leads</th></tr></thead><tbody>
            @forelse ($bySource as $row)<tr><td>{{ $row->label }}</td><td>{{ number_format($row->total) }}</td></tr>@empty<tr><td colspan="2" class="empty">No leads in this range.</td></tr>@endforelse
        </tbody></table></div>
    </section>
</div>
<section class="panel">
    <h2>Leads by team member</h2>
    <div class="table-wrap"><table><thead><tr><th>Team</th><th>Member</th><th>Leads</th></tr></thead><tbody>
        @forelse ($byAssignee as $row)<tr><td>{{ $row->team_name }}</td><td>{{ $row->assignee_name }}</td><td>{{ number_format($row->total) }}</td></tr>@empty<tr><td colspan="3" class="empty">No leads in this range.</td></tr>@endforelse
    </tbody></table></div>
</section>
@endsection
