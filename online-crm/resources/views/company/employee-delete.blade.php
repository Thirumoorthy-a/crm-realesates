@extends('layouts.app')
@section('title', 'Delete employee')
@section('content')
<section class="panel"><h1>Delete employee?</h1><p>You are about to permanently delete <strong>{{ $employee->name }}</strong> ({{ $employee->email }}).</p><p>This cannot be undone. Employees linked to CRM records cannot be deleted; disable their account instead to preserve history.</p><form method="post" action="{{ route('employees.destroy',$employee) }}" class="stack-form">@csrf @method('delete')<label><input type="checkbox" name="confirmed" value="1" required> I confirm that I want to delete this employee.</label><div><button type="submit" style="background:#dc2626">Yes, delete employee</button> <a href="{{ route('employees.index') }}">Cancel</a></div></form></section>
@endsection
