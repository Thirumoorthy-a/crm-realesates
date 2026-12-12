@extends('layouts.app')
@section('title', 'Visitor register')
@section('content')
<div class="page-heading"><div><p class="eyebrow">Reception &amp; walk-ins</p><h1>Visitor register</h1><p class="muted">Add a walk-in from the lead entry form. Receptionists see only their own visitor entries.</p></div><a href="{{ route('leads.index') }}">Add walk-in &rarr;</a></div>
<section class="panel"><div class="table-wrap"><table><thead><tr><th>Visit</th><th>Visitor</th><th>Phone</th><th>Lead</th><th>Executive</th><th>Remarks</th></tr></thead><tbody>@forelse($visitors as $visitor)<tr><td>{{ $visitor->visited_at }}</td><td>{{ $visitor->name }}</td><td>{{ $visitor->phone }}</td><td>{{ $visitor->lead_number }}</td><td>{{ $visitor->executive }}</td><td>{{ $visitor->remarks }}</td></tr>@empty<tr><td colspan="6" class="empty">No visitor entries in your scope.</td></tr>@endforelse</tbody></table></div>{{ $visitors->links() }}</section>
@endsection
