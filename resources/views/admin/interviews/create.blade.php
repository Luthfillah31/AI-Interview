@extends('layouts.admin')

@section('title', 'Invite Candidate — VoiceScreen Admin')

@section('content')
<h1 class="text-xl font-semibold text-slate-900 mb-6">Create Interview Invite</h1>

<form action="{{ route('admin.interviews.store') }}" method="POST" class="bg-white border border-slate-200 rounded-lg p-6 space-y-5 max-w-2xl">
    @csrf

    <div>
        <label for="job_role_id" class="block text-sm font-medium text-slate-700">Job Role</label>
        <select name="job_role_id" id="job_role_id" required
                class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm bg-white focus:border-slate-900 focus:outline-none">
            <option value="">Select a role...</option>
            @foreach ($jobRoles as $role)
                <option value="{{ $role->id }}" @selected(old('job_role_id') == $role->id)>
                    {{ $role->title }} ({{ $role->max_questions }} questions)
                </option>
            @endforeach
        </select>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label for="candidate_name" class="block text-sm font-medium text-slate-700">Candidate Name</label>
            <input type="text" name="candidate_name" id="candidate_name" required value="{{ old('candidate_name') }}"
                   class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>
        <div>
            <label for="candidate_email" class="block text-sm font-medium text-slate-700">Candidate Email</label>
            <input type="email" name="candidate_email" id="candidate_email" required value="{{ old('candidate_email') }}"
                   class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
        </div>
    </div>

    <div>
        <label for="resume_text" class="block text-sm font-medium text-slate-700">Resume / Background Context (Optional)</label>
        <textarea name="resume_text" id="resume_text" rows="6"
                  placeholder="Paste plain-text resume or key project highlights..."
                  class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">{{ old('resume_text') }}</textarea>
    </div>

    <div class="flex items-center gap-3">
        <button type="submit" class="px-4 py-2 rounded-md bg-slate-900 text-white text-sm font-medium hover:bg-slate-800">
            Generate Invite Link
        </button>
        <a href="{{ route('admin.interviews.index') }}" class="text-sm text-slate-600 hover:text-slate-900">Cancel</a>
    </div>
</form>
@endsection
