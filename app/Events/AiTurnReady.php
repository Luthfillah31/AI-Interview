<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AiTurnReady implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public readonly string $interviewUuid,
        public readonly int $messageId,
        public readonly string $text,
        public readonly string $stage,
        public readonly int $questionCount,
        public readonly int $maxQuestions,
        public readonly ?string $audioUrl,
        public readonly bool $shouldEndInterview,
        public readonly int $latencyMs,
        public readonly ?string $clientTurnId = null,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel("interview.{$this->interviewUuid}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ai.turn.ready';
    }
}
