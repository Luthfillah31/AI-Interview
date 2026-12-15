<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InterviewMessage extends Model
{
    use HasFactory;

    public const SENDER_AI = 'ai';
    public const SENDER_CANDIDATE = 'candidate';
    public const SENDER_SYSTEM = 'system';

    protected $fillable = [
        'interview_id',
        'sender',
        'content',
        'stage',
        'latency_ms',
        'client_turn_id',
        'is_flagged_injection',
    ];

    protected function casts(): array
    {
        return [
            'latency_ms' => 'integer',
            'is_flagged_injection' => 'boolean',
        ];
    }

    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class);
    }
}
