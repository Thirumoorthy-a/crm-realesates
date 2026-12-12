@extends('layouts.app')
@section('title', 'Employee call reports')
@section('content')
@php($formatDuration = fn ($seconds) => sprintf('%02d:%02d:%02d', intdiv((int) $seconds, 3600), intdiv((int) $seconds, 60) % 60, (int) $seconds % 60))
<div class="page-heading"><h1>Employee call reports</h1></div>
<section class="panel"><form method="get" class="lead-form"><label>From<input type="date" name="from" value="{{ $from }}" required></label><label>To<input type="date" name="to" value="{{ $to }}" required></label><label>Employee<select name="employee_id"><option value="">All permitted employees</option>@foreach($staff as $person)<option value="{{ $person->id }}" @selected($employee_id == $person->id)>{{ $person->name }}</option>@endforeach</select></label><div><button>Show report</button></div></form></section>
<section class="panel"><p>Attempts count dialler launches, not verified telephone calls. Connections and talk time are confirmed by the employee. Cancelled dialling can remain unconfirmed until a result is saved.</p><div class="two-column">
@foreach(['attempted'=>'Call attempts','connected'=>'Connected (confirmed)','talk_seconds'=>'Talk time (HH:MM:SS)','average_seconds'=>'Average duration (HH:MM:SS)','unconfirmed'=>'Awaiting call result'] as $key=>$label)
<article class="panel"><h2>{{ $label }}</h2><strong>{{ str_ends_with($key, 'seconds') ? $formatDuration(round($summary->$key)) : $summary->$key }}</strong></article>
@endforeach
</div><div class="table-wrap"><table><thead><tr><th>Employee</th><th>Attempted</th><th>Connected</th><th>Talk time (HH:MM:SS)</th><th>Average (HH:MM:SS)</th></tr></thead><tbody>@foreach($employees as $person)<tr><td>{{ $person->name }}</td><td>{{ $person->attempted }}</td><td>{{ $person->connected }}</td><td>{{ $formatDuration($person->talk_seconds) }}</td><td>{{ $formatDuration(round($person->average_seconds)) }}</td></tr>@endforeach</tbody></table></div></section>
<section class="panel"><h2>Call history</h2><div class="table-wrap"><table><thead><tr><th>Date/time</th><th>Employee</th><th>Lead</th><th>Dialler</th><th>Result</th><th>Talk seconds</th></tr></thead><tbody>@foreach($calls as $call)<tr><td>{{ $call->started_at }}</td><td>{{ $call->employee_name }}</td><td>{{ $call->lead_name ?? 'Deleted lead' }}</td><td>{{ $call->dial_status }}</td><td>{{ $call->result ?? 'Unconfirmed' }}
@if($call->user_id === auth()->id() && $call->lead_id && ! $call->completed_at && $call->dial_status === 'DIALLED')
<details><summary>Confirm result</summary><form method="post" action="{{ route('leads.calls.complete', [$call->lead_id, $call->client_id]) }}" class="stack-form">@csrf @method('PATCH')<label>Result<select name="result"><option value="NO_ANSWER">No answer</option><option value="CONNECTED">Connected</option><option value="BUSY">Busy</option><option value="CANCELLED">Cancelled / did not call</option><option value="WRONG_NUMBER">Wrong number</option></select></label><label>Talk seconds<input type="number" name="duration_seconds" min="0" max="86400" value="0" required></label><label>Notes<textarea name="remarks" required maxlength="5000"></textarea></label><button>Save result</button></form></details>
@endif
</td><td>{{ $call->duration_seconds ?? '—' }}</td></tr>@endforeach</tbody></table></div>{{ $calls->withQueryString()->links() }}</section>
@endsection
