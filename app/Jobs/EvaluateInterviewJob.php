<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Interview;
use App\Services\Interview\InterviewEvaluatorService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class EvaluateInterviewJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly Interview $interview,
    ) {}

    public function handle(InterviewEvaluatorService $evaluator): void
    {
        $evaluator->evaluate($this->interview);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('EvaluateInterviewJob failed', [
            'interview_id' => $this->interview->id,
            'interview_uuid' => $this->interview->uuid,
            'error' => $exception->getMessage(),
        ]);
    }
}
