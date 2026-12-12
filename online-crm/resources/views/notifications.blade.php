@extends('layouts.app')
@section('title', 'Notifications')
@section('content')
<div class="page-heading"><h1>Notifications</h1></div><section class="panel">@forelse($notifications as $notification)<article class="record-details"><p><a href="{{ $notification->data['url'] }}">{{ $notification->data['message'] }}</a><span class="muted"> · {{ $notification->created_at->diffForHumans() }}</span></p>@if(!$notification->read_at)<form method="post" action="{{ route('notifications.read', $notification->id) }}">@csrf<button class="secondary small-button">Mark read</button></form>@else<span class="muted">Read</span>@endif</article>@empty<p class="empty">No notifications yet.</p>@endforelse{{ $notifications->links() }}</section>
@endsection
