<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreJobRoleRequest;
use App\Http\Requests\UpdateJobRoleRequest;
use App\Models\JobRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class JobRoleController extends Controller
{
    public function index(): View
    {
        $jobRoles = JobRole::withCount('interviews')->latest()->get();

        return view('admin.job-roles.index', compact('jobRoles'));
    }

    public function create(): View
    {
        return view('admin.job-roles.create');
    }

    public function store(StoreJobRoleRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        JobRole::create([
            'title' => $validated['title'],
            'description' => $validated['description'],
            'max_questions' => (int) $validated['max_questions'],
            'rubric_json' => array_values($validated['rubric']),
        ]);

        return redirect()
            ->route('admin.job-roles.index')
            ->with('status', 'Job role created.');
    }

    public function edit(JobRole $jobRole): View
    {
        return view('admin.job-roles.edit', compact('jobRole'));
    }

    public function update(UpdateJobRoleRequest $request, JobRole $jobRole): RedirectResponse
    {
        $validated = $request->validated();

        $jobRole->update([
            'title' => $validated['title'],
            'description' => $validated['description'],
            'max_questions' => (int) $validated['max_questions'],
            'rubric_json' => array_values($validated['rubric']),
        ]);

        return redirect()
            ->route('admin.job-roles.index')
            ->with('status', 'Job role updated.');
    }

    public function destroy(JobRole $jobRole): RedirectResponse
    {
        $jobRole->delete();

        return redirect()
            ->route('admin.job-roles.index')
            ->with('status', 'Job role deleted.');
    }
}
