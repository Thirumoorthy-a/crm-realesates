@extends('layouts.app')

@section('title', 'Sign in')
@section('content')
<section class="auth-card">
    <p class="eyebrow">{{ \App\Models\Company::find(1)?->name ?? config('app.name') }}</p>
    <h1>Sign in</h1>
    <p class="muted">Employees and administrators sign in with their company email and password.</p>
    <form method="post" action="{{ route('login.store') }}" class="stack-form" x-data="{ showPassword: false }">
        @csrf
        <label>Email
            <input type="email" name="email" autocomplete="username" value="{{ old('email') }}" required autofocus>
        </label>
        <label>Password
            <input type="password" :type="showPassword ? 'text' : 'password'" name="password" autocomplete="current-password" required>
        </label>
        <button type="button" class="secondary small-button" @click="showPassword = !showPassword" :aria-pressed="showPassword" x-text="showPassword ? 'Hide password' : 'Show password'">Show password</button>
        <label class="checkbox-label"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
        <button type="submit">Sign in</button><a href="{{ route('password.request') }}">Forgot password?</a>
    </form>
</section>
@endsection
