<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Recruiter Admin — AI Voice Interviewer')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-900 antialiased min-h-screen">
    <nav class="bg-white border-b border-slate-200">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between">
            <div class="flex items-center gap-6">
                <a href="{{ route('admin.interviews.index') }}" class="font-semibold text-sm tracking-tight text-slate-900">
                    VoiceScreen Admin
                </a>
                <div class="flex items-center gap-4 text-sm">
                    <a href="{{ route('admin.interviews.index') }}"
                       class="{{ request()->routeIs('admin.interviews.*') ? 'text-slate-900 font-medium' : 'text-slate-600 hover:text-slate-900' }}">
                        Interviews
                    </a>
                    <a href="{{ route('admin.job-roles.index') }}"
                       class="{{ request()->routeIs('admin.job-roles.*') ? 'text-slate-900 font-medium' : 'text-slate-600 hover:text-slate-900' }}">
                        Job Roles
                    </a>
                </div>
            </div>
            <span class="text-xs px-2 py-1 rounded border {{ config('interview.mock_mode') ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800' }}">
                {{ config('interview.mock_mode') ? 'Mock Mode' : 'Live API Mode' }}
            </span>
        </div>
    </nav>

    <main class="max-w-6xl mx-auto px-4 sm:px-6 py-8">
        @if (session('status'))
            <div class="mb-6 rounded-md bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-6 rounded-md bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-800">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
