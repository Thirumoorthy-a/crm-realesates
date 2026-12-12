@extends('layouts.app')
@section('title', 'Reset password')
@section('content')
<section class="auth-card"><h1>Reset password</h1><form method="post" action="{{ route('password.reset.store') }}" class="stack-form">@csrf<input type="hidden" name="token" value="{{ $token }}"><label>Email<input type="email" name="email" value="{{ old('email', $email) }}" required></label><label>New password<input type="password" name="password" minlength="8" autocomplete="new-password" required></label><label>Confirm password<input type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required></label><button>Reset password</button></form></section>
@endsection
