@extends('layouts.app')
@section('title', 'Forgot password')
@section('content')
<section class="auth-card"><h1>Forgot password</h1><p class="muted">Request a secure reset link for your company account.</p><form method="post" action="{{ route('password.email') }}" class="stack-form">@csrf<label>Email<input type="email" name="email" autocomplete="email" required></label><button>Send reset link</button><a href="{{ route('login') }}">Back to sign in</a></form></section>
@endsection
