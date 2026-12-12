@extends('layouts.app')
@section('title', 'Audit history')
@section('content')
<div class="page-heading"><div><p class="eyebrow">Administration</p><h1>Audit history</h1><p class="muted">Recorded configuration changes. Passwords and credentials are excluded.</p></div></div>
<section class="panel"><div class="table-wrap"><table><thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Record</th><th>Changes</th></tr></thead><tbody>@forelse($entries as $entry)<tr><td>{{ $entry->created_at }}</td><td>{{ $entry->actor ?? 'System' }}</td><td>{{ $entry->action }}</td><td>{{ class_basename($entry->subject_type) }} #{{ $entry->subject_id }}</td><td><details><summary>View changes</summary><pre class="audit-json">{{ json_encode(json_decode($entry->changes), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></details></td></tr>@empty<tr><td colspan="5" class="empty">Changes to company, branches and projects will appear here.</td></tr>@endforelse</tbody></table></div>{{ $entries->links() }}</section>
@endsection
