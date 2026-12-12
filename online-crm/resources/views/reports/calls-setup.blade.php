@extends('layouts.app')
@section('title', 'Employee call reports')
@section('content')
<section class="panel">
<h1>Call reports setup pending</h1>
@if(auth()->user()->isAdmin())
<p>In phpMyAdmin, select your CRM database and import <strong>docs/CALL_REPORTS_SETUP.sql</strong> from the server update ZIP. Then refresh this page.</p>
<p>This adds the call tracking table and preserves existing leads and connections.</p>
@else
<p>Please ask your administrator to complete call tracking setup.</p>
@endif
<a href="{{ url('/leads') }}">Back to Leads</a>
</section>
@endsection
