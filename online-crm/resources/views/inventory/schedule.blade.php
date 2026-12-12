@extends('layouts.app')
@section('title', 'Payment schedule')
@section('content')
<div class="page-heading"><div><p class="eyebrow">Booking #{{ $booking->id }} &middot; {{ $booking->lead->name }}</p><h1>Payment schedule</h1><p class="muted">Sale value INR {{ $booking->total_sale_value }}. Planned instalments are separate from received payments.</p></div><a href="{{ route('bookings.receipt',$booking) }}">Download booking PDF</a></div>
<section class="panel"><div class="table-wrap"><table><thead><tr><th>Instalment</th><th>Due date</th><th>Planned amount INR</th></tr></thead><tbody>@forelse($instalments as $row)<tr><td>{{ $row->label }}</td><td>{{ $row->due_on }}</td><td>{{ $row->amount }}</td></tr>@empty<tr><td colspan="3" class="empty">No instalments planned.</td></tr>@endforelse</tbody></table></div></section>
@can('manage-company')<section class="panel"><h2>Add planned instalment</h2><form method="post" action="{{ route('bookings.schedule.store',$booking) }}" class="lead-form">@csrf<label>Label<input name="label" required maxlength="150"></label><label>Due date<input type="date" name="due_on" required></label><label>Amount INR<input type="number" name="amount" min="0.01" step="0.01" required></label><div class="wide"><button>Add instalment</button></div></form></section>@endcan
@endsection
