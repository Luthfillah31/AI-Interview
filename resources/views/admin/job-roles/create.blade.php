@extends('layouts.admin')

@section('title', 'Create Job Role — VoiceScreen Admin')

@section('content')
<h1 class="text-xl font-semibold text-slate-900 mb-6">Create Job Role</h1>

<form action="{{ route('admin.job-roles.store') }}" method="POST">
    @csrf
    @include('admin.job-roles._form', ['jobRole' => null])
</form>
@endsection
