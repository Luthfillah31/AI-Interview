<?php

declare(strict_types=1);

namespace App\Http\Controllers\Candidate;

use App\Http\Controllers\Controller;
use App\Models\Interview;
use Illuminate\View\View;

class InterviewRoomController extends Controller
{
    public function show(Interview $interview): View
    {
        $interview->load(['jobRole', 'messages']);

        return view('candidate.room', [
            'interview' => $interview,
            'mockMode' => (bool) config('interview.mock_mode'),
            'sttProvider' => (string) config('interview.stt.provider', 'browser'),
            'ttsProvider' => (string) config('interview.tts.provider', 'browser'),
        ]);
    }
}
