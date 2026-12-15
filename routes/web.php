<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\InterviewController;
use App\Http\Controllers\Admin\JobRoleController;
use App\Http\Controllers\Candidate\InterviewRoomController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('admin.interviews.index'));

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::resource('job-roles', JobRoleController::class)->except(['show']);
    Route::resource('interviews', InterviewController::class)->except(['edit', 'update']);
});

Route::get('/interview/{interview:uuid}', [InterviewRoomController::class, 'show'])
    ->name('candidate.interview.show');
