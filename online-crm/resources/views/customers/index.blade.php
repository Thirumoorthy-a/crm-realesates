@extends('layouts.app')
@section('title', 'Customers')
@section('content')
<div class="page-heading"><div><p class="eyebrow">Customer relationships</p><h1>Customers</h1><p class="muted">One customer identity, multiple project enquiries.</p></div></div>
<section class="panel"><form method="get" class="filters"><input name="q" value="{{ request('q') }}" placeholder="Name, mobile or email" aria-label="Search customers"><button>Search</button></form><div class="table-wrap"><table><thead><tr><th>Customer</th><th>Mobile</th><th>Email</th><th>City</th></tr></thead><tbody>@forelse($customers as $customer)<tr><td><a href="{{ route('customers.show', $customer) }}">#{{ $customer->id }} {{ $customer->name ?: 'Unnamed customer' }}</a></td><td>{{ $customer->phone }}</td><td>{{ $customer->email }}</td><td>{{ $customer->city }}</td></tr>@empty<tr><td colspan="4" class="empty">No customers in your scope.</td></tr>@endforelse</tbody></table></div>{{ $customers->links() }}</section>
@endsection
