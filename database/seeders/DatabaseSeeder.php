<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Interview;
use App\Models\JobRole;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $role = JobRole::updateOrCreate(
            ['title' => 'Junior Data & AI Engineer'],
            [
                'description' => 'Build and maintain reliable Python/SQL data pipelines, integrate LLM and embedding APIs into production workflows, and monitor data quality and latency.',
                'max_questions' => 5,
                'rubric_json' => [
                    [
                        'name' => 'Data Pipelines & SQL Fundamentals',
                        'weight' => 30,
                        'anchors' => [
                            '1' => 'Struggles with basic joins, aggregations, or incremental loads.',
                            '2' => 'Writes working SQL queries but misses indexing or idempotency.',
                            '3' => 'Designs idempotent ETL jobs with partitioning and basic schema checks.',
                            '4' => 'Optimizes query plans, handles late-arriving data, and enforces SLAs.',
                        ],
                    ],
                    [
                        'name' => 'Python & LLM/ML Integration',
                        'weight' => 30,
                        'anchors' => [
                            '1' => 'Cannot explain API error handling, rate limits, or prompt structure.',
                            '2' => 'Calls LLM APIs synchronously without retries or structured validation.',
                            '3' => 'Implements structured JSON outputs, timeouts, and basic evaluation.',
                            '4' => 'Balances latency, cost, fallback routing, and deterministic evals.',
                        ],
                    ],
                    [
                        'name' => 'System Reliability & Debugging',
                        'weight' => 25,
                        'anchors' => [
                            '1' => 'Relies on guesswork; no structured logging or alerting.',
                            '2' => 'Checks ad-hoc logs without isolating root causes.',
                            '3' => 'Uses structured logs, metrics, and dead-letter queues to debug failures.',
                            '4' => 'Proactively instruments latency/error budgets and automates recovery.',
                        ],
                    ],
                    [
                        'name' => 'Technical Communication & Ownership',
                        'weight' => 15,
                        'anchors' => [
                            '1' => 'Answers are vague and avoid concrete trade-offs.',
                            '2' => 'Describes tasks completed without explaining why decisions were made.',
                            '3' => 'Clearly explains technical decisions, trade-offs, and constraints.',
                            '4' => 'Communicates crisp root causes, measurable impact, and next steps.',
                        ],
                    ],
                ],
            ]
        );

        Interview::updateOrCreate(
            ['uuid' => '11111111-2222-4333-8444-555555555555'],
            [
                'job_role_id' => $role->id,
                'candidate_name' => 'Alex Rivera',
                'candidate_email' => 'alex.rivera@example.com',
                'resume_text' => "Junior Data Engineer (1.5 years experience).\n- Built Python + PostgreSQL ingestion pipelines processing 2M daily events with dbt tests.\n- Integrated OpenAI/Gemini structured extraction with Pydantic validation and exponential backoff.\n- Reduced p95 pipeline latency by 35% via batching and composite indexes.",
                'status' => Interview::STATUS_PENDING,
                'current_stage' => Interview::STAGE_INTRO,
                'question_count' => 0,
                'started_at' => null,
                'completed_at' => null,
            ]
        );
    }
}
