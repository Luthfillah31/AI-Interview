<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInterviewRequest;
use App\Models\Interview;
use App\Models\JobRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class InterviewController extends Controller
{
    public function index(): View
    {
        $interviews = Interview::with(['jobRole', 'evaluation'])
            ->latest()
            ->get();

        return view('admin.interviews.index', compact('interviews'));
    }

    public function create(): View
    {
        $jobRoles = JobRole::orderBy('title')->get();

        return view('admin.interviews.create', compact('jobRoles'));
    }

    public function store(StoreInterviewRequest $request): RedirectResponse
    {
        $interview = Interview::create($request->validated());

        return redirect()
            ->route('admin.interviews.show', $interview)
            ->with('status', 'Interview invite created.');
    }

    public function show(Interview $interview): View
    {
        $interview->load(['jobRole', 'messages', 'evaluation']);

        return view('admin.interviews.show', compact('interview'));
    }

    public function destroy(Interview $interview): RedirectResponse
    {
        $interview->delete();

        return redirect()
            ->route('admin.interviews.index')
            ->with('status', 'Interview deleted.');
    }
}
