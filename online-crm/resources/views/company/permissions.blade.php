@extends('layouts.app')
@section('title','Roles & permissions')
@section('content')
<div class="page-heading"><div><p class="eyebrow">Super Admin controls</p><h1>Roles &amp; permissions</h1><p class="muted">Capabilities apply together with server-side record scopes. Super Admin retains full access.</p></div></div>
@foreach($roles as $role)<section class="panel"><h2>{{ $role->label }}</h2><form method="post" action="{{ route('permissions.update',$role->id) }}" class="stack-form">@csrf @method('put')@foreach($permissions as $permission)<label class="checkbox-label"><input type="checkbox" name="permission_ids[]" value="{{ $permission->id }}" @checked($grants->get($role->id,collect())->contains('permission_id',$permission->id))>{{ $permission->name }}</label>@endforeach<button>Save {{ $role->label }} permissions</button></form></section>@endforeach
@endsection
