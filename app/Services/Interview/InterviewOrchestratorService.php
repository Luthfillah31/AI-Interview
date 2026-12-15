<?php

declare(strict_types=1);

namespace App\Services\Interview;

use App\Events\AiTurnReady;
use App\Events\InterviewCompleted;
use App\Jobs\EvaluateInterviewJob;
use App\Models\Interview;
use App\Models\InterviewMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class InterviewOrchestratorService
{
    private const BANNED_OPENERS = [
        "that's a fantastic answer",
        'thats a fantastic answer',
        'thank you for sharing that insight',
        'thanks for sharing that insight',
        "let's dive into",
        'lets dive into',
        'great! moving on',
        'great, moving on',
        'certainly! here is my next question',
        'certainly, here is my next question',
        'great answer',
        'awesome answer',
    ];

    public function __construct(
        private readonly TextToSpeechService $tts,
    ) {}

    /**
     * Start the interview (or return the latest AI turn if already in progress).
     *
     * @return array<string, mixed>
     */
    public function startInterview(Interview $interview): array
    {
        $interview->loadMissing('jobRole', 'messages');

        if ($interview->isFinished()) {
            throw new RuntimeException('Interview has already finished.');
        }

        if ($interview->status === Interview::STATUS_IN_PROGRESS) {
            $latestAi = $interview->messages()
                ->where('sender', InterviewMessage::SENDER_AI)
                ->latest('id')
                ->first();

            if ($latestAi !== null) {
                return [
                    'message_id' => $latestAi->id,
                    'spoken_reply' => $latestAi->content,
                    'stage' => $interview->current_stage,
                    'question_count' => $interview->question_count,
                    'max_questions' => $interview->jobRole->max_questions,
                    'audio_url' => $this->tts->synthesize($latestAi->content, $interview->uuid, $latestAi->id),
                    'should_end_interview' => false,
                    'latency_ms' => $latestAi->latency_ms ?? 0,
                ];
            }
        }

        $startedNs = hrtime(true);
        $firstName = explode(' ', trim($interview->candidate_name))[0] ?: $interview->candidate_name;
        $roleTitle = $interview->jobRole->title;

        $openingReply = $this->sanitizeSpokenText(
            "Hi {$firstName}, I'm conducting your technical screen for the {$roleTitle} role today. To start, briefly walk me through a recent project where you owned a technical decision from design to production."
        );

        $latencyMs = (int) round((hrtime(true) - $startedNs) / 1_000_000);

        $aiMessage = DB::transaction(function () use ($interview, $openingReply, $latencyMs): InterviewMessage {
            $interview->update([
                'status' => Interview::STATUS_IN_PROGRESS,
                'current_stage' => Interview::STAGE_INTRO,
                'started_at' => $interview->started_at ?? now(),
            ]);

            return $interview->messages()->create([
                'sender' => InterviewMessage::SENDER_AI,
                'content' => $openingReply,
                'stage' => Interview::STAGE_INTRO,
                'latency_ms' => $latencyMs,
            ]);
        });

        $audioUrl = $this->tts->synthesize($openingReply, $interview->uuid, $aiMessage->id);

        $payload = [
            'message_id' => $aiMessage->id,
            'spoken_reply' => $openingReply,
            'stage' => $interview->current_stage,
            'question_count' => $interview->question_count,
            'max_questions' => $interview->jobRole->max_questions,
            'audio_url' => $audioUrl,
            'should_end_interview' => false,
            'latency_ms' => $latencyMs,
        ];

        broadcast(new AiTurnReady(
            interviewUuid: $interview->uuid,
            messageId: $aiMessage->id,
            text: $openingReply,
            stage: $interview->current_stage,
            questionCount: $interview->question_count,
            maxQuestions: $interview->jobRole->max_questions,
            audioUrl: $audioUrl,
            shouldEndInterview: false,
            latencyMs: $latencyMs,
        ));

        return $payload;
    }

    /**
     * Process a finalized candidate transcript turn and generate the next AI turn.
     *
     * @return array<string, mixed>
     */
    public function handleCandidateTurn(Interview $interview, string $transcript): array
    {
        $interview->loadMissing('jobRole', 'messages');

        if ($interview->isFinished()) {
            throw new RuntimeException('Cannot submit a turn to a finished interview.');
        }

        if ($interview->status === Interview::STATUS_PENDING) {
            $interview->update([
                'status' => Interview::STATUS_IN_PROGRESS,
                'started_at' => now(),
            ]);
        }

        $startedNs = hrtime(true);

        $interview->messages()->create([
            'sender' => InterviewMessage::SENDER_CANDIDATE,
            'content' => trim($transcript),
            'stage' => $interview->current_stage,
        ]);

        $interview->refresh()->load('jobRole', 'messages');

        $decision = config('interview.mock_mode')
            ? $this->generateMockTurn($interview)
            : $this->generateLiveTurn($interview);

        $spokenReply = $this->sanitizeSpokenText((string) $decision['spoken_reply']);
        $nextStage = $this->normalizeStage((string) $decision['next_stage'], $interview->current_stage);
        $incrementQuestion = (bool) ($decision['increment_question'] ?? false);
        $shouldEnd = (bool) ($decision['should_end_interview'] ?? false);

        $maxQuestions = $interview->jobRole->max_questions;
        $newQuestionCount = $interview->question_count + ($incrementQuestion ? 1 : 0);

        if ($newQuestionCount >= $maxQuestions && $nextStage !== Interview::STAGE_CLOSING && ! $shouldEnd) {
            $nextStage = Interview::STAGE_CLOSING;
        }

        $latencyMs = (int) round((hrtime(true) - $startedNs) / 1_000_000);

        $aiMessage = DB::transaction(function () use ($interview, $spokenReply, $nextStage, $newQuestionCount, $latencyMs): InterviewMessage {
            $interview->update([
                'current_stage' => $nextStage,
                'question_count' => $newQuestionCount,
            ]);

            return $interview->messages()->create([
                'sender' => InterviewMessage::SENDER_AI,
                'content' => $spokenReply,
                'stage' => $nextStage,
                'latency_ms' => $latencyMs,
            ]);
        });

        $audioUrl = $this->tts->synthesize($spokenReply, $interview->uuid, $aiMessage->id);

        broadcast(new AiTurnReady(
            interviewUuid: $interview->uuid,
            messageId: $aiMessage->id,
            text: $spokenReply,
            stage: $nextStage,
            questionCount: $newQuestionCount,
            maxQuestions: $maxQuestions,
            audioUrl: $audioUrl,
            shouldEndInterview: $shouldEnd,
            latencyMs: $latencyMs,
        ));

        if ($shouldEnd) {
            $this->finalizeInterview($interview);
        }

        return [
            'message_id' => $aiMessage->id,
            'spoken_reply' => $spokenReply,
            'stage' => $nextStage,
            'question_count' => $newQuestionCount,
            'max_questions' => $maxQuestions,
            'audio_url' => $audioUrl,
            'should_end_interview' => $shouldEnd,
            'latency_ms' => $latencyMs,
        ];
    }

    /**
     * Idempotently transition the interview to evaluating and dispatch async evaluation.
     */
    public function finalizeInterview(Interview $interview): void
    {
        $interview->refresh();

        if ($interview->isFinished()) {
            return;
        }

        $completedAt = now();

        $interview->update([
            'status' => Interview::STATUS_EVALUATING,
            'current_stage' => Interview::STAGE_CLOSING,
            'completed_at' => $completedAt,
        ]);

        broadcast(new InterviewCompleted(
            interviewUuid: $interview->uuid,
            status: Interview::STATUS_EVALUATING,
            completedAt: $completedAt->toIso8601String(),
        ));

        EvaluateInterviewJob::dispatch($interview);
    }

    /**
     * @return array{spoken_reply: string, next_stage: string, increment_question: bool, should_end_interview: bool}
     */
    private function generateMockTurn(Interview $interview): array
    {
        $maxQuestions = $interview->jobRole->max_questions;
        $currentCount = $interview->question_count;
        $rubric = $interview->jobRole->rubric_json ?? [];

        if ($interview->current_stage === Interview::STAGE_CLOSING) {
            return [
                'spoken_reply' => 'Understood, we have everything we need for our review. Thank you for your time today, and our team will follow up shortly.',
                'next_stage' => Interview::STAGE_CLOSING,
                'increment_question' => false,
                'should_end_interview' => true,
            ];
        }

        if ($currentCount >= $maxQuestions) {
            return [
                'spoken_reply' => 'That covers my core technical questions for today. Before we wrap up, what is one question you have about our engineering team or architecture?',
                'next_stage' => Interview::STAGE_CLOSING,
                'increment_question' => false,
                'should_end_interview' => false,
            ];
        }

        $competency = $rubric[$currentCount % max(1, count($rubric))]['name'] ?? 'System Design & Execution';
        $nextIndex = $currentCount + 1;

        $promptsByIndex = [
            1 => "Got it. Focusing on {$competency}, what concrete metrics or failure modes did you monitor in that workflow, and how did you debug issues when latency spiked?",
            2 => "Makes sense. Regarding {$competency}, walk me through a trade-off you made between simplicity and performance, and what broke first under load.",
            3 => "Understood. On {$competency}, how do you validate data quality or model output before changes reach downstream users?",
            4 => "Clear. Thinking about {$competency}, tell me about a time a production pipeline or API integration failed silently and how you caught it.",
            5 => "Noted. For {$competency}, how would you design a retry and observability strategy if an upstream dependency timed out intermittently?",
        ];

        $reply = $promptsByIndex[$nextIndex]
            ?? "Understood. On {$competency}, give me a specific example of how you tested edge cases and verified reliability before shipping.";

        return [
            'spoken_reply' => $reply,
            'next_stage' => Interview::STAGE_CORE_QUESTIONS,
            'increment_question' => true,
            'should_end_interview' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function generateLiveTurn(Interview $interview): array
    {
        $systemPrompt = $this->buildSystemPrompt($interview);
        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];

        foreach ($interview->messages as $msg) {
            if ($msg->sender === InterviewMessage::SENDER_SYSTEM) {
                continue;
            }
            $messages[] = [
                'role' => $msg->sender === InterviewMessage::SENDER_AI ? 'assistant' : 'user',
                'content' => $msg->content,
            ];
        }

        $provider = (string) config('interview.llm.provider', 'openrouter');

        $rawJson = $provider === 'gemini'
            ? $this->callGemini($systemPrompt, $messages)
            : $this->callOpenRouter($messages);

        $decoded = json_decode($rawJson, true);

        if (! is_array($decoded) || empty($decoded['spoken_reply'])) {
            Log::error('LLM orchestrator returned invalid JSON payload', [
                'interview_id' => $interview->id,
                'raw' => $rawJson,
            ]);

            throw new RuntimeException('LLM returned an invalid turn structure.');
        }

        return $decoded;
    }

    private function buildSystemPrompt(Interview $interview): string
    {
        $role = $interview->jobRole;
        $rubricJson = json_encode($role->rubric_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $resume = $interview->resume_text ?: 'No resume text provided.';

        return <<<PROMPT
You are a senior technical interviewer conducting a live voice interview for the role: {$role->title}.

JOB DESCRIPTION:
{$role->description}

COMPETENCY RUBRIC:
{$rubricJson}

CANDIDATE:
Name: {$interview->candidate_name}
Resume:
{$resume}

INTERVIEW STATE:
- current_stage: {$interview->current_stage}
- question_count: {$interview->question_count}
- max_questions: {$role->max_questions}

STRICT CONVERSATIONAL ANTI-SLOP RULES:
1. NEVER use sycophantic, robotic, or filler openers such as:
   - "That's a fantastic answer!"
   - "Thank you for sharing that insight."
   - "Let's dive into..."
   - "Great! Moving on..."
   - "Certainly! Here is my next question:"
2. Keep spoken_reply to a MAXIMUM of 2 concise sentences: one brief, neutral acknowledgment or targeted probe, followed by one concrete technical question (or closing statement).
3. Format spoken_reply strictly for natural Text-to-Speech pronunciation: plain spoken text only. ZERO markdown, ZERO bullet points, ZERO asterisks, ZERO code blocks, ZERO parentheticals.
4. Stage progression rules:
   - From "intro", transition to "core_questions" and set increment_question=true.
   - During "core_questions", ask rubric-aligned questions until question_count reaches max_questions.
   - Once question_count >= max_questions, transition to "closing", invite one candidate question, and set increment_question=false.
   - When already in "closing" and the candidate has responded, set should_end_interview=true and give a brief, polite sign-off.

OUTPUT FORMAT (STRICT JSON ONLY):
{
  "spoken_reply": "Plain spoken text only, max 2 sentences.",
  "next_stage": "intro|core_questions|closing",
  "increment_question": true,
  "should_end_interview": false
}
PROMPT;
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    private function callOpenRouter(array $messages): string
    {
        $apiKey = (string) config('interview.llm.openrouter_api_key');
        $model = (string) config('interview.llm.openrouter_fast_model');

        if ($apiKey === '') {
            throw new RuntimeException('OPENROUTER_API_KEY is required when LLM_PROVIDER=openrouter.');
        }

        $response = Http::withToken($apiKey)
            ->withHeaders(['Content-Type' => 'application/json'])
            ->timeout(20)
            ->post('https://openrouter.ai/api/v1/chat/completions', [
                'model' => $model,
                'messages' => $messages,
                'temperature' => 0.3,
                'response_format' => ['type' => 'json_object'],
            ]);

        if ($response->failed()) {
            Log::error('OpenRouter orchestrator call failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new RuntimeException('OpenRouter LLM request failed.');
        }

        return (string) ($response->json('choices.0.message.content') ?? '');
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     */
    private function callGemini(string $systemPrompt, array $messages): string
    {
        $apiKey = (string) config('interview.llm.gemini_api_key');
        $model = (string) config('interview.llm.gemini_fast_model');

        if ($apiKey === '') {
            throw new RuntimeException('GEMINI_API_KEY is required when LLM_PROVIDER=gemini.');
        }

        $contents = [];
        foreach ($messages as $msg) {
            if ($msg['role'] === 'system') {
                continue;
            }
            $contents[] = [
                'role' => $msg['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $msg['content']]],
            ];
        }

        $response = Http::timeout(20)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}", [
                'systemInstruction' => [
                    'parts' => [['text' => $systemPrompt]],
                ],
                'contents' => $contents,
                'generationConfig' => [
                    'temperature' => 0.3,
                    'responseMimeType' => 'application/json',
                ],
            ]);

        if ($response->failed()) {
            Log::error('Gemini orchestrator call failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new RuntimeException('Gemini LLM request failed.');
        }

        return (string) ($response->json('candidates.0.content.parts.0.text') ?? '');
    }

    private function sanitizeSpokenText(string $text): string
    {
        $clean = str_replace(['**', '*', '`', '#', '_'], '', $text);
        $clean = (string) preg_replace('/\([^)]*\)/', '', $clean);
        $clean = (string) preg_replace('/\s+/', ' ', trim($clean));

        foreach (self::BANNED_OPENERS as $banned) {
            if (str_starts_with(mb_strtolower($clean), $banned)) {
                $clean = ltrim(mb_substr($clean, mb_strlen($banned)), " ,.!:-\t");
                $clean = ucfirst($clean);
                break;
            }
        }

        return $clean;
    }

    private function normalizeStage(string $candidateStage, string $fallback): string
    {
        $allowed = [
            Interview::STAGE_INTRO,
            Interview::STAGE_CORE_QUESTIONS,
            Interview::STAGE_CLOSING,
        ];

        return in_array($candidateStage, $allowed, true) ? $candidateStage : $fallback;
    }
}
