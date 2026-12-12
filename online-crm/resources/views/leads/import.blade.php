@extends('layouts.app')

@section('title', 'Import leads')
@section('content')
<section class="panel import-panel">
    <p class="eyebrow">Manual lead upload</p>
    <h1>Import CSV or Excel</h1>
    <p>Upload CSV, XML-based Excel 2003 <code>.xls</code>, or <code>.xlsx</code> (first worksheet). Legacy binary <code>.xls</code> files should be saved as <code>.xlsx</code> or CSV first.</p>
    <p>Include a <code>FULL_NAME</code> or <code>PHONE</code> column. Optional columns include <code>EMAIL</code>, <code>source</code>, <code>campaign_name</code>, <code>requirement</code>, <code>COMPANY_NAME</code>, and <code>STREET_ADDRESS</code>. Tab-delimited lead-ad exports are supported.</p>
    <p>Maximum size: 5 MB. Maximum rows: 5,000. Duplicate phone numbers and invalid rows are skipped and counted.</p>
    <form method="post" action="{{ route('imports.store') }}" enctype="multipart/form-data" class="stack-form">
        @csrf
        @if (auth()->user()->isAdmin())
            <label>Assign leads to
                <select name="assignee_id" required>
                    <option value="">Choose active team member</option>
                    @foreach ($members as $member)
                        <option value="{{ $member->id }}" @selected((string) old('assignee_id') === (string) $member->id)>{{ $member->team->name }} - {{ $member->name }}</option>
                    @endforeach
                </select>
            </label>
        @else
            <p class="muted">Imported leads will be assigned to you ({{ auth()->user()->team?->name ?? 'no team' }}).</p>
        @endif
        <label>Default lead source
            <select name="default_source" required>
                <option value="">Choose source</option>
                @foreach ($sources as $source)
                    <option value="{{ $source }}" @selected(old('default_source', 'Facebook Ads') === $source)>{{ $source }}</option>
                @endforeach
            </select>
        </label>
        <label>CSV or Excel file
            <input type="file" name="upload" accept=".csv,.xls,.xlsx,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
        </label>
        <button type="submit">Upload and assign leads</button>
    </form>
</section>
@endsection
