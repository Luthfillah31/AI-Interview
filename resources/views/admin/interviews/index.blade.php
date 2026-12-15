@extends('layouts.admin')

@section('title', 'Interviews — VoiceScreen Admin')

@section('content')
<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-900">Interviews</h1>
        <p class="text-sm text-slate-600 mt-1">Manage candidate voice screening links and evaluation scorecards.</p>
    </div>
    <a href="{{ route('admin.interviews.create') }}"
       class="inline-flex items-center px-3.5 py-2 rounded-md bg-slate-900 text-white text-sm font-medium hover:bg-slate-800">
        Invite Candidate
    </a>
</div>

<div class="bg-white border border-slate-200 rounded-lg overflow-hidden">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs font-medium text-slate-500 uppercase tracking-wider">
            <tr>
                <th class="px-4 py-3">Candidate</th>
                <th class="px-4 py-3">Role</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Progress</th>
                <th class="px-4 py-3">Score</th>
                <th class="px-4 py-3 text-right">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-200">
            @forelse ($interviews as $interview)
                <tr>
                    <td class="px-4 py-3">
                        <div class="font-medium text-slate-900">{{ $interview->candidate_name }}</div>
                        <div class="text-xs text-slate-500">{{ $interview->candidate_email }}</div>
                    </td>
                    <td class="px-4 py-3 text-slate-700">{{ $interview->jobRole->title }}</td>
                    <td class="px-4 py-3">
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium
                            {{ match($interview->status) {
                                'completed' => 'bg-emerald-50 text-emerald-700 border border-emerald-200',
                                'evaluating' => 'bg-blue-50 text-blue-700 border border-blue-200',
                                'in_progress' => 'bg-amber-50 text-amber-700 border border-amber-200',
                                default => 'bg-slate-100 text-slate-700 border border-slate-200',
                            } }}">
                            {{ str_replace('_', ' ', ucfirst($interview->status)) }}
                        </span>
                    </td>
                    <td class="px-4 py-3 text-slate-600">
                        {{ $interview->question_count }} / {{ $interview->jobRole->max_questions }}
                    </td>
                    <td class="px-4 py-3 font-medium text-slate-900">
                        {{ $interview->evaluation ? $interview->evaluation->overall_score . '/100' : '—' }}
                    </td>
                    <td class="px-4 py-3 text-right space-x-3">
                        <a href="{{ route('candidate.interview.show', $interview) }}" target="_blank"
                           class="text-slate-600 hover:text-slate-900 font-medium">Open Room</a>
                        <a href="{{ route('admin.interviews.show', $interview) }}"
                           class="text-slate-900 hover:underline font-medium">Scorecard</a>
                        <form action="{{ route('admin.interviews.destroy', $interview) }}" method="POST" class="inline" onsubmit="return confirm('Delete this interview?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-red-600 hover:text-red-800 font-medium">Delete</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-4 py-8 text-center text-slate-500">No interviews created yet.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
