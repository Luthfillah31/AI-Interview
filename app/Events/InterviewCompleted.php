<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class InterviewCompleted implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public readonly string $interviewUuid,
        public readonly string $status,
        public readonly string $completedAt,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel("interview.{$this->interviewUuid}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'interview.completed';
    }
}
