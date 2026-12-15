<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Interview extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_EVALUATING = 'evaluating';
    public const STATUS_COMPLETED = 'completed';

    public const STAGE_INTRO = 'intro';
    public const STAGE_CORE_QUESTIONS = 'core_questions';
    public const STAGE_CLOSING = 'closing';

    protected $fillable = [
        'uuid',
        'job_role_id',
        'candidate_name',
        'candidate_email',
        'resume_text',
        'status',
        'current_stage',
        'question_count',
        'current_competency_index',
        'followup_count',
        'memory_summary',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'question_count' => 'integer',
            'current_competency_index' => 'integer',
            'followup_count' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Interview $interview): void {
            if (empty($interview->uuid)) {
                $interview->uuid = (string) Str::uuid();
            }
        });
    }

    public function jobRole(): BelongsTo
    {
        return $this->belongsTo(JobRole::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(InterviewMessage::class)->orderBy('id');
    }

    public function evaluation(): HasOne
    {
        return $this->hasOne(InterviewEvaluation::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_EVALUATING, self::STATUS_COMPLETED], true);
    }
}
