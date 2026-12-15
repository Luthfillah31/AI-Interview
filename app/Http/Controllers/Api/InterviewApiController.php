<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SubmitTurnRequest;
use App\Models\Interview;
use App\Services\Interview\InterviewOrchestratorService;
use App\Services\Interview\SpeechTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class InterviewApiController extends Controller
{
    public function speechToken(Interview $interview, SpeechTokenService $tokenService): JsonResponse
    {
        if ($interview->isFinished()) {
            return response()->json(['message' => 'Interview has already ended.'], 409);
        }

        try {
            return response()->json($tokenService->createTemporaryToken());
        } catch (RuntimeException $e) {
            Log::error('Failed to issue speech token', [
                'interview_uuid' => $interview->uuid,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => $e->getMessage()], 502);
        } catch (Throwable $e) {
            Log::error('Unexpected error issuing speech token', [
                'interview_uuid' => $interview->uuid,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'Unable to issue speech token.'], 500);
        }
    }

    public function start(Interview $interview, InterviewOrchestratorService $orchestrator): JsonResponse
    {
        if ($interview->isFinished()) {
            return response()->json(['message' => 'Interview has already ended.'], 409);
        }

        try {
            $payload = $orchestrator->startInterview($interview);

            return response()->json($payload);
        } catch (RuntimeException $e) {
            Log::error('Failed to start interview', [
                'interview_uuid' => $interview->uuid,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => $e->getMessage()], 502);
        } catch (Throwable $e) {
            Log::error('Unexpected error starting interview', [
                'interview_uuid' => $interview->uuid,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'Unable to start interview.'], 500);
        }
    }

    public function turn(
        SubmitTurnRequest $request,
        Interview $interview,
        InterviewOrchestratorService $orchestrator,
    ): JsonResponse {
        if ($interview->isFinished()) {
            return response()->json(['message' => 'Interview has already ended.'], 409);
        }

        try {
            $payload = $orchestrator->handleCandidateTurn(
                interview: $interview,
                transcript: (string) $request->validated('transcript'),
                clientTurnId: $request->validated('client_turn_id'),
                interruptedPrevious: (bool) $request->boolean('interrupted_previous', false),
            );

            return response()->json($payload);
        } catch (RuntimeException $e) {
            Log::error('Failed to process candidate turn', [
                'interview_uuid' => $interview->uuid,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => $e->getMessage()], 502);
        } catch (Throwable $e) {
            Log::error('Unexpected error processing candidate turn', [
                'interview_uuid' => $interview->uuid,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'Unable to process interview turn.'], 500);
        }
    }

    public function end(Interview $interview, InterviewOrchestratorService $orchestrator): JsonResponse
    {
        try {
            $orchestrator->finalizeInterview($interview);
            $interview->refresh();

            return response()->json([
                'status' => $interview->status,
                'completed_at' => $interview->completed_at?->toIso8601String(),
            ]);
        } catch (Throwable $e) {
            Log::error('Failed to finalize interview', [
                'interview_uuid' => $interview->uuid,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'Unable to finalize interview.'], 500);
        }
    }

    public function status(Interview $interview): JsonResponse
    {
        $interview->loadMissing(['jobRole', 'messages']);

        return response()->json([
            'uuid' => $interview->uuid,
            'status' => $interview->status,
            'current_stage' => $interview->current_stage,
            'question_count' => $interview->question_count,
            'max_questions' => $interview->jobRole->max_questions,
            'current_competency_index' => $interview->current_competency_index,
            'followup_count' => $interview->followup_count,
            'memory_summary' => $interview->memory_summary,
            'messages' => $interview->messages->map(fn ($m) => [
                'id' => $m->id,
                'sender' => $m->sender,
                'content' => $m->content,
                'stage' => $m->stage,
                'latency_ms' => $m->latency_ms,
                'created_at' => $m->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }
}
