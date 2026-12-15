<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\AiTurnReady;
use App\Events\InterviewCompleted;
use App\Jobs\EvaluateInterviewJob;
use App\Models\Interview;
use App\Models\JobRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InterviewFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_crud_job_roles(): void
    {
        $payload = [
            'title' => 'Backend Platform Engineer',
            'description' => 'Build distributed PHP and Go services.',
            'max_questions' => 4,
            'rubric' => [
                [
                    'name' => 'API Design',
                    'weight' => 100,
                    'anchors' => [
                        '1' => 'Unclear endpoints',
                        '2' => 'Basic REST',
                        '3' => 'Clean validation and error codes',
                        '4' => 'Idempotent, well-documented contracts',
                    ],
                ],
            ],
        ];

        $this->post(route('admin.job-roles.store'), $payload)
            ->assertRedirect(route('admin.job-roles.index'));

        $role = JobRole::where('title', 'Backend Platform Engineer')->firstOrFail();

        $this->put(route('admin.job-roles.update', $role), [
            ...$payload,
            'title' => 'Senior Backend Platform Engineer',
        ])->assertRedirect(route('admin.job-roles.index'));

        $this->assertDatabaseHas('job_roles', ['title' => 'Senior Backend Platform Engineer']);

        $this->delete(route('admin.job-roles.destroy', $role))
            ->assertRedirect(route('admin.job-roles.index'));

        $this->assertDatabaseMissing('job_roles', ['id' => $role->id]);
    }

    public function test_admin_can_create_interview_and_candidate_room_renders(): void
    {
        $role = $this->createSampleRole(3);

        $response = $this->post(route('admin.interviews.store'), [
            'job_role_id' => $role->id,
            'candidate_name' => 'Jordan Lee',
            'candidate_email' => 'jordan@example.com',
            'resume_text' => 'Built ETL pipelines in Python and SQL.',
        ]);

        $interview = Interview::where('candidate_email', 'jordan@example.com')->firstOrFail();
        $response->assertRedirect(route('admin.interviews.show', $interview));

        $this->get(route('candidate.interview.show', $interview))
            ->assertOk()
            ->assertSee('Jordan Lee')
            ->assertSee($role->title);
    }

    public function test_speech_token_endpoint_returns_mock_token(): void
    {
        config()->set('interview.mock_mode', true);
        $interview = $this->createSampleInterview(3);

        $this->postJson(route('api.interview.speech-token', $interview))
            ->assertOk()
            ->assertJson([
                'token' => 'mock-deepgram-token',
                'expires_in' => 600,
                'mock' => true,
            ]);
    }

    public function test_full_mock_interview_lifecycle_and_evaluation(): void
    {
        config()->set('interview.mock_mode', true);
        Storage::fake('public');
        Event::fake([AiTurnReady::class, InterviewCompleted::class]);

        $interview = $this->createSampleInterview(2);

        $startResponse = $this->postJson(route('api.interview.start', $interview))
            ->assertOk()
            ->assertJsonStructure([
                'message_id',
                'spoken_reply',
                'stage',
                'question_count',
                'max_questions',
                'audio_url',
                'should_end_interview',
                'latency_ms',
            ]);

        $firstMessageId = $startResponse->json('message_id');
        Storage::disk('public')->assertExists("tts/{$interview->uuid}/{$firstMessageId}.wav");

        $candidateTurns = [
            'I designed an idempotent Python and PostgreSQL pipeline using batch upserts and structured logging to track row counts.',
            'We monitored p95 query latency and dead-letter queue depth, and traced spikes back to a missing composite index.',
            'What does the onboarding process look like for the data team in the first ninety days?',
        ];

        $lastResponse = null;
        foreach ($candidateTurns as $text) {
            $lastResponse = $this->postJson(route('api.interview.turn', $interview), [
                'transcript' => $text,
            ])->assertOk();
        }

        $this->assertTrue((bool) $lastResponse?->json('should_end_interview'));

        Event::assertDispatched(AiTurnReady::class);
        Event::assertDispatched(InterviewCompleted::class);

        $interview->refresh();
        $this->assertSame(Interview::STATUS_COMPLETED, $interview->status);
        $this->assertNotNull($interview->evaluation);
        $this->assertGreaterThan(0, $interview->evaluation->overall_score);

        $firstQuote = $interview->evaluation->competency_scores_json[0]['verbatim_quote'] ?? '';
        $this->assertSame($candidateTurns[0], $firstQuote);

        $this->get(route('admin.interviews.show', $interview))
            ->assertOk()
            ->assertSee('Evidence-Grounded Scorecard')
            ->assertSee($candidateTurns[0]);
    }

    public function test_manual_end_endpoint_idempotently_dispatches_evaluation_job(): void
    {
        config()->set('interview.mock_mode', true);
        Queue::fake();
        Event::fake([InterviewCompleted::class]);

        $interview = $this->createSampleInterview(3);
        $interview->update(['status' => Interview::STATUS_IN_PROGRESS]);

        $this->postJson(route('api.interview.end', $interview))
            ->assertOk()
            ->assertJson(['status' => Interview::STATUS_EVALUATING]);

        Queue::assertPushed(EvaluateInterviewJob::class, 1);

        // Second call is idempotent and does not dispatch a duplicate job
        $this->postJson(route('api.interview.end', $interview))
            ->assertOk()
            ->assertJson(['status' => Interview::STATUS_EVALUATING]);

        Queue::assertPushed(EvaluateInterviewJob::class, 1);
    }

    private function createSampleRole(int $maxQuestions): JobRole
    {
        return JobRole::create([
            'title' => 'Junior Data & AI Engineer',
            'description' => 'Build Python and SQL pipelines with LLM integrations.',
            'max_questions' => $maxQuestions,
            'rubric_json' => [
                [
                    'name' => 'Data Pipelines & SQL',
                    'weight' => 50,
                    'anchors' => [
                        '1' => 'Weak SQL',
                        '2' => 'Basic SQL',
                        '3' => 'Idempotent pipelines',
                        '4' => 'Optimized SLAs',
                    ],
                ],
                [
                    'name' => 'System Reliability',
                    'weight' => 50,
                    'anchors' => [
                        '1' => 'No monitoring',
                        '2' => 'Ad-hoc logs',
                        '3' => 'Structured telemetry',
                        '4' => 'Proactive SLOs',
                    ],
                ],
            ],
        ]);
    }

    private function createSampleInterview(int $maxQuestions): Interview
    {
        $role = $this->createSampleRole($maxQuestions);

        return Interview::create([
            'job_role_id' => $role->id,
            'candidate_name' => 'Alex Rivera',
            'candidate_email' => 'alex@example.com',
            'resume_text' => 'Python, PostgreSQL, LLM APIs.',
        ]);
    }
}
