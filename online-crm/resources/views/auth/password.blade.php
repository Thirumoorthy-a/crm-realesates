@extends('layouts.app')

@section('title', 'Change password')
@section('content')
<section class="auth-card">
    <h1>Change password</h1>
    <p class="muted">Use a unique password with at least 8 characters.</p>
    <form method="post" action="{{ route('password.update') }}" class="stack-form">
        @csrf @method('PUT')
        <label>Current password
            <input type="password" name="current_password" autocomplete="current-password" required>
        </label>
        <label>New password
            <input type="password" name="password" minlength="8" autocomplete="new-password" required>
        </label>
        <label>Confirm new password
            <input type="password" name="password_confirmation" minlength="8" autocomplete="new-password" required>
        </label>
        <button type="submit">Change password</button>
    </form>
</section>
@endsection
