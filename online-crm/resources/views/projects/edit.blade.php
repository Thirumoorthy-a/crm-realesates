@extends('layouts.app')
@section('title', 'Edit project')
@section('content')
<div class="page-heading"><h1>Edit {{ $project->name }}</h1><a href="{{ route('projects.index') }}">Back to projects</a></div>
<p><a href="{{ route('documents.index',['project',$project->id]) }}">Project images &amp; approval documents</a></p><section class="panel"><form method="post" action="{{ route('projects.update', $project) }}">@method('put')@include('projects.form')</form></section>
@endsection
