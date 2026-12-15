@extends('layouts.admin')

@section('title', "Scorecard: {$interview->candidate_name} — VoiceScreen Admin")

@section('content')
<div class="flex flex-wrap items-start justify-between gap-4 mb-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-900">{{ $interview->candidate_name }}</h1>
        <p class="text-sm text-slate-600">{{ $interview->candidate_email }} · {{ $interview->jobRole->title }}</p>
    </div>

    <div class="flex items-center gap-2" x-data="{ copied: false }">
        <input type="text" readonly value="{{ route('candidate.interview.show', $interview) }}"
               class="w-72 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-700">
        <button type="button"
                @click="navigator.clipboard.writeText('{{ route('candidate.interview.show', $interview) }}'); copied = true; setTimeout(() => copied = false, 2000)"
                class="px-3 py-1.5 rounded-md border border-slate-300 bg-white text-xs font-medium text-slate-700 hover:bg-slate-50">
            <span x-text="copied ? 'Copied' : 'Copy Link'"></span>
        </button>
        <a href="{{ route('candidate.interview.show', $interview) }}" target="_blank"
           class="px-3 py-1.5 rounded-md bg-slate-900 text-white text-xs font-medium hover:bg-slate-800">
            Open Room
        </a>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 space-y-6">
        @if ($interview->evaluation)
            <div class="bg-white border border-slate-200 rounded-lg p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-slate-200 pb-4">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">Evidence-Grounded Scorecard</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Completed {{ $interview->completed_at?->diffForHumans() ?? 'recently' }}</p>
                    </div>
                    <div class="text-right">
                        <div class="text-2xl font-bold text-slate-900">{{ $interview->evaluation->overall_score }}<span class="text-sm font-normal text-slate-500">/100</span></div>
                        <div class="text-xs text-slate-500">Overall Score</div>
                    </div>
                </div>

                <p class="text-sm text-slate-700 leading-relaxed">{{ $interview->evaluation->summary }}</p>

                <div class="space-y-3">
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-500">Competency Breakdown</h3>
                    @foreach ($interview->evaluation->competency_scores_json ?? [] as $comp)
                        <div class="border border-slate-200 rounded-md p-4 bg-slate-50/50 space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-medium text-slate-900">{{ $comp['competency'] ?? 'Competency' }}</span>
                                <div class="flex items-center gap-2">
                                    @if (!empty($comp['quote_verified']))
                                        <span class="text-[11px] font-medium px-2 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-700">
                                            Verified Quote
                                        </span>
                                    @else
                                        <span class="text-[11px] font-medium px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-slate-600">
                                            No Evidence
                                        </span>
                                    @endif
                                    <span class="text-xs font-semibold px-2 py-0.5 rounded bg-white border border-slate-200 text-slate-800">
                                        {{ $comp['score'] ?? 0 }} / {{ $comp['max_score'] ?? 4 }} ({{ $comp['weight'] ?? 0 }}%)
                                    </span>
                                </div>
                            </div>
                            @if (!empty($comp['anchor_matched']))
                                <div class="text-xs text-slate-500">
                                    Rubric anchor ({{ $comp['score'] ?? 1 }}): {{ $comp['anchor_matched'] }}
                                </div>
                            @endif
                            <blockquote class="text-xs italic text-slate-700 border-l-2 border-slate-300 pl-3">
                                "{{ $comp['verbatim_quote'] ?? 'No evidence provided' }}"
                            </blockquote>
                            <p class="text-xs text-slate-600">{{ $comp['rationale'] ?? '' }}</p>
                        </div>
                    @endforeach
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2">
                    <div class="border border-emerald-200 bg-emerald-50/40 rounded-md p-4">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-emerald-800 mb-2">Strengths</h3>
                        <ul class="space-y-1.5 text-xs text-slate-700 list-disc pl-4">
                            @foreach ($interview->evaluation->strengths_json ?? [] as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="border border-red-200 bg-red-50/40 rounded-md p-4">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-red-800 mb-2">Red Flags / Gaps</h3>
                        <ul class="space-y-1.5 text-xs text-slate-700 list-disc pl-4">
                            @foreach ($interview->evaluation->red_flags_json ?? [] as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @else
            <div class="bg-white border border-slate-200 rounded-lg p-6 text-sm text-slate-600">
                Status: <span class="font-medium text-slate-900">{{ ucfirst(str_replace('_', ' ', $interview->status)) }}</span>.
                @if ($interview->status === 'evaluating')
                    Evaluation job is queued and running. Refresh in a few seconds.
                @else
                    Scorecard will appear after the interview concludes.
                @endif
            </div>
        @endif

        <div class="bg-white border border-slate-200 rounded-lg p-6">
            <h2 class="text-base font-semibold text-slate-900 mb-4">Full Transcript</h2>
            <div class="space-y-3">
                @forelse ($interview->messages as $msg)
                    <div class="border rounded-md p-3 {{ $msg->is_flagged_injection ? 'border-red-300 bg-red-50/50' : ($msg->sender === 'ai' ? 'border-slate-200 bg-slate-50' : 'border-slate-200 bg-white') }}">
                        <div class="flex items-center justify-between text-xs text-slate-500 mb-1">
                            <span class="font-semibold uppercase {{ $msg->sender === 'ai' ? 'text-slate-700' : 'text-blue-700' }}">
                                {{ $msg->sender === 'ai' ? 'AI Interviewer' : $interview->candidate_name }}
                                @if ($msg->is_flagged_injection)
                                    <span class="ml-2 px-1.5 py-0.5 rounded bg-red-100 text-red-700 border border-red-200">Flagged Injection</span>
                                @endif
                            </span>
                            <span>
                                {{ $msg->stage }}
                                @if ($msg->latency_ms !== null)
                                    · {{ $msg->latency_ms }}ms
                                @endif
                            </span>
                        </div>
                        <p class="text-sm text-slate-800">{{ $msg->content }}</p>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">No messages recorded yet.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="space-y-6">
        <div class="bg-white border border-slate-200 rounded-lg p-5 space-y-3 text-sm">
            <h2 class="font-semibold text-slate-900">Interview Details</h2>
            <div class="flex justify-between">
                <span class="text-slate-500">UUID</span>
                <span class="font-mono text-xs text-slate-700">{{ $interview->uuid }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-slate-500">Stage</span>
                <span class="text-slate-800">{{ $interview->current_stage }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-slate-500">Questions</span>
                <span class="text-slate-800">{{ $interview->question_count }} / {{ $interview->jobRole->max_questions }}</span>
            </div>
            @if ($interview->resume_text)
                <div class="pt-2 border-t border-slate-200">
                    <div class="text-xs font-medium text-slate-500 mb-1">Resume Context</div>
                    <p class="text-xs text-slate-700 whitespace-pre-line">{{ $interview->resume_text }}</p>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
