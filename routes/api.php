<?php

declare(strict_types=1);

use App\Http\Controllers\Api\InterviewApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('interview/{interview:uuid}')->name('api.interview.')->group(function (): void {
    Route::post('/speech-token', [InterviewApiController::class, 'speechToken'])->name('speech-token');
    Route::post('/start', [InterviewApiController::class, 'start'])->name('start');
    Route::post('/turn', [InterviewApiController::class, 'turn'])->name('turn');
    Route::post('/end', [InterviewApiController::class, 'end'])->name('end');
    Route::get('/status', [InterviewApiController::class, 'status'])->name('status');
});
