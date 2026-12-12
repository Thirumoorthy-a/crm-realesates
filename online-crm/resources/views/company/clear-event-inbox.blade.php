@extends('layouts.app')
@section('title', 'Clear Event inbox')
@section('content')
<section class="panel"><h1>Clear Event inbox?</h1><p>Remove all current events from this inbox so you can monitor new arrivals from now on.</p><p><strong>Your leads, customers and enquiry history will stay unchanged.</strong> Old failed events will no longer be available to retry. Pending imports can finish in the background. Minimal event IDs are retained to prevent duplicate imports.</p><form method="post" action="{{ route('integrations.clear') }}" class="stack-form">@csrf<label><input type="checkbox" name="confirmed" value="1" required> Yes, clear only the Event inbox.</label><div><button type="submit">Clear Event inbox</button> <a href="{{ route('integrations.index') }}">Cancel</a></div></form></section>
@endsection
