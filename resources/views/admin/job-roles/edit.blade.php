@extends('layouts.admin')

@section('title', 'Edit Job Role — VoiceScreen Admin')

@section('content')
<h1 class="text-xl font-semibold text-slate-900 mb-6">Edit Job Role: {{ $jobRole->title }}</h1>

<form action="{{ route('admin.job-roles.update', $jobRole) }}" method="POST">
    @csrf
    @method('PUT')
    @include('admin.job-roles._form', ['jobRole' => $jobRole])
</form>
@endsection
