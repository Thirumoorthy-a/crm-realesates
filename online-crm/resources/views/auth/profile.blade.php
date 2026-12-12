@extends('layouts.app')
@section('title', 'My profile')
@section('content')
<div class="page-heading"><h1>My profile</h1></div><section class="panel import-panel"><p>{{ auth()->user()->email }} · {{ config('roles.'.auth()->user()->role, 'Sales executive') }}</p><form method="post" action="{{ route('profile.update') }}" class="stack-form">@csrf @method('put')<label>Name<input name="name" value="{{ old('name', auth()->user()->name) }}" maxlength="150" required></label><button>Update profile</button><a href="{{ route('password.edit') }}">Change password</a></form></section>
@endsection
