@extends('layouts.admin')

@section('title', 'Job Roles — VoiceScreen Admin')

@section('content')
<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-900">Job Roles</h1>
        <p class="text-sm text-slate-600 mt-1">Define role descriptions and 4-point evaluation rubrics.</p>
    </div>
    <a href="{{ route('admin.job-roles.create') }}"
       class="inline-flex items-center px-3.5 py-2 rounded-md bg-slate-900 text-white text-sm font-medium hover:bg-slate-800">
        New Job Role
    </a>
</div>

<div class="bg-white border border-slate-200 rounded-lg overflow-hidden">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">
            <tr>
                <th class="px-4 py-3">Role Title</th>
                <th class="px-4 py-3">Competencies</th>
                <th class="px-4 py-3">Max Questions</th>
                <th class="px-4 py-3">Interviews</th>
                <th class="px-4 py-3 text-right">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-200">
            @forelse ($jobRoles as $role)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $role->title }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ count($role->rubric_json ?? []) }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $role->max_questions }}</td>
                    <td class="px-4 py-3 text-slate-600">{{ $role->interviews_count }}</td>
                    <td class="px-4 py-3 text-right space-x-3">
                        <a href="{{ route('admin.job-roles.edit', $role) }}" class="text-slate-700 hover:text-slate-900 font-medium">Edit</a>
                        <form action="{{ route('admin.job-roles.destroy', $role) }}" method="POST" class="inline" onsubmit="return confirm('Delete this job role?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-600 hover:text-red-800 font-medium">Delete</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="px-4 py-8 text-center text-slate-500">No job roles created yet.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
