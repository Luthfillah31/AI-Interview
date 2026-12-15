<?php

declare(strict_types=1);

namespace App\Services\Interview;

use App\Models\Interview;
use App\Models\InterviewEvaluation;
use App\Models\InterviewMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class InterviewEvaluatorService
{
    public function evaluate(Interview $interview): InterviewEvaluation
    {
        $interview->loadMissing('jobRole', 'messages');

        $payload = config('interview.mock_mode')
            ? $this->evaluateMock($interview)
            : $this->evaluateLive($interview);

        $evaluation = InterviewEvaluation::updateOrCreate(
            ['interview_id' => $interview->id],
            [
                'overall_score' => max(0, min(100, (int) $payload['overall_score'])),
                'competency_scores_json' => $payload['competency_scores'],
                'strengths_json' => $payload['strengths'],
                'red_flags_json' => $payload['red_flags'],
                'summary' => (string) $payload['summary'],
            ]
        );

        $interview->update([
            'status' => Interview::STATUS_COMPLETED,
            'completed_at' => $interview->completed_at ?? now(),
        ]);

        return $evaluation;
    }

    /**
     * @return array<string, mixed>
     */
    private function evaluateMock(Interview $interview): array
    {
        $rubric = $interview->jobRole->rubric_json ?? [];
        $candidateMessages = $interview->messages
            ->where('sender', InterviewMessage::SENDER_CANDIDATE)
            ->values();

        $competencyScores = [];
        $weightedSum = 0.0;
        $totalWeight = 0.0;
        $strengths = [];
        $redFlags = [];

        foreach ($rubric as $index => $item) {
            $name = (string) ($item['name'] ?? "Competency {$index}");
            $weight = (float) ($item['weight'] ?? 25);
            $totalWeight += $weight;

            $msg = $candidateMessages->get($index);
            if ($msg !== null && trim($msg->content) !== '') {
                $wordCount = str_word_count($msg->content);
                $score = $wordCount >= 18 ? 4 : ($wordCount >= 8 ? 3 : 2);
                $quote = $msg->content;
                $evidenceNote = $score >= 3
                    ? "Candidate provided concrete technical detail in response ({$wordCount} words)."
                    : 'Candidate gave a brief response lacking deep implementation specifics.';

                if ($score >= 3) {
                    $strengths[] = "{$name}: {$evidenceNote} (\"{$quote}\")";
                } else {
                    $redFlags[] = "{$name}: Limited depth in response (\"{$quote}\").";
                }
            } else {
                $score = 1;
                $quote = 'No evidence provided';
                $evidenceNote = 'No candidate response recorded for this competency.';
                $redFlags[] = "{$name}: No evidence provided during the interview.";
            }

            $weightedSum += ($score / 4) * $weight;

            $competencyScores[] = [
                'competency' => $name,
                'weight' => $weight,
                'score' => $score,
                'max_score' => 4,
                'verbatim_quote' => $quote,
                'rationale' => $evidenceNote,
            ];
        }

        $overallScore = $totalWeight > 0
            ? (int) round(($weightedSum / $totalWeight) * 100)
            : 0;

        if ($strengths === []) {
            $strengths[] = 'No verified technical strengths observed in recorded transcript.';
        }
        if ($redFlags === []) {
            $redFlags[] = 'None identified from recorded transcript.';
        }

        $count = $candidateMessages->count();

        return [
            'overall_score' => $overallScore,
            'competency_scores' => $competencyScores,
            'strengths' => $strengths,
            'red_flags' => $redFlags,
            'summary' => "Evaluated {$count} candidate turns against {$interview->jobRole->title} rubric with an overall weighted score of {$overallScore}/100.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function evaluateLive(Interview $interview): array
    {
        $rubricJson = json_encode($interview->jobRole->rubric_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $transcriptLines = $interview->messages->map(function (InterviewMessage $msg): string {
            $speaker = strtoupper($msg->sender);

            return "[{$speaker} | {$msg->stage}]: {$msg->content}";
        })->implode("\n");

        $prompt = <<<PROMPT
You are an evidence-driven technical hiring evaluator. Evaluate the candidate's interview transcript strictly against the provided rubric.

ROLE: {$interview->jobRole->title}
RUBRIC:
{$rubricJson}

TRANSCRIPT:
{$transcriptLines}

ANTI-SLOP EVALUATION RULES (STRICT):
1. NEVER write vague fluff such as "Demonstrated strong communication skills", "Good cultural fit", or "Showed enthusiasm".
2. Every competency in competency_scores MUST cite an exact verbatim quote from a [CANDIDATE] message in the transcript above, OR literally state "No evidence provided".
3. Score each competency on the rubric's 1-4 scale and compute overall_score (0-100) weighted by competency weights.
4. Strengths and red_flags must reference specific technical claims, omissions, or quotes from the transcript.

OUTPUT STRICT JSON ONLY:
{
  "overall_score": 0,
  "competency_scores": [
    {
      "competency": "Name",
      "weight": 25,
      "score": 1,
      "max_score": 4,
      "verbatim_quote": "Exact candidate quote or No evidence provided",
      "rationale": "Concrete evidence-based explanation"
    }
  ],
  "strengths": ["Concrete strength with evidence"],
  "red_flags": ["Specific gap or risk with evidence"],
  "summary": "Concise 2-3 sentence evidence-grounded hiring summary."
}
PROMPT;

        $provider = (string) config('interview.llm.provider', 'openrouter');
        $rawJson = $provider === 'gemini'
            ? $this->callGemini($prompt)
            : $this->callOpenRouter($prompt);

        $decoded = json_decode($rawJson, true);

        if (! is_array($decoded) || ! isset($decoded['overall_score'], $decoded['competency_scores'])) {
            Log::error('Evaluator LLM returned invalid JSON', [
                'interview_id' => $interview->id,
                'raw' => $rawJson,
            ]);

            throw new RuntimeException('Evaluator LLM returned invalid evaluation JSON.');
        }

        return [
            'overall_score' => (int) $decoded['overall_score'],
            'competency_scores' => is_array($decoded['competency_scores']) ? $decoded['competency_scores'] : [],
            'strengths' => is_array($decoded['strengths'] ?? null) ? $decoded['strengths'] : [],
            'red_flags' => is_array($decoded['red_flags'] ?? null) ? $decoded['red_flags'] : [],
            'summary' => (string) ($decoded['summary'] ?? ''),
        ];
    }

    private function callOpenRouter(string $prompt): string
    {
        $apiKey = (string) config('interview.llm.openrouter_api_key');
        $model = (string) config('interview.llm.openrouter_eval_model');

        if ($apiKey === '') {
            throw new RuntimeException('OPENROUTER_API_KEY is required when LLM_PROVIDER=openrouter.');
        }

        $response = Http::withToken($apiKey)
            ->withHeaders(['Content-Type' => 'application/json'])
            ->timeout(45)
            ->post('https://openrouter.ai/api/v1/chat/completions', [
                'model' => $model,
                'messages' => [
                    ['role' => 'user', 'content' => $prompt],
                ],
                'temperature' => 0.1,
                'response_format' => ['type' => 'json_object'],
            ]);

        if ($response->failed()) {
            Log::error('OpenRouter evaluator call failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new RuntimeException('OpenRouter evaluator request failed.');
        }

        return (string) ($response->json('choices.0.message.content') ?? '');
    }

    private function callGemini(string $prompt): string
    {
        $apiKey = (string) config('interview.llm.gemini_api_key');
        $model = (string) config('interview.llm.gemini_eval_model');

        if ($apiKey === '') {
            throw new RuntimeException('GEMINI_API_KEY is required when LLM_PROVIDER=gemini.');
        }

        $response = Http::timeout(45)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}", [
                'contents' => [
                    ['role' => 'user', 'parts' => [['text' => $prompt]]],
                ],
                'generationConfig' => [
                    'temperature' => 0.1,
                    'responseMimeType' => 'application/json',
                ],
            ]);

        if ($response->failed()) {
            Log::error('Gemini evaluator call failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new RuntimeException('Gemini evaluator request failed.');
        }

        return (string) ($response->json('candidates.0.content.parts.0.text') ?? '');
    }
}
