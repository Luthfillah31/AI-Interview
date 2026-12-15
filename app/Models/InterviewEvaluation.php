<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InterviewEvaluation extends Model
{
    use HasFactory;

    protected $fillable = [
        'interview_id',
        'overall_score',
        'competency_scores_json',
        'strengths_json',
        'red_flags_json',
        'summary',
    ];

    protected function casts(): array
    {
        return [
            'overall_score' => 'integer',
            'competency_scores_json' => 'array',
            'strengths_json' => 'array',
            'red_flags_json' => 'array',
        ];
    }

    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class);
    }
}
