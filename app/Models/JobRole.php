<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobRole extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'description',
        'rubric_json',
        'max_questions',
    ];

    protected function casts(): array
    {
        return [
            'rubric_json' => 'array',
            'max_questions' => 'integer',
        ];
    }

    public function interviews(): HasMany
    {
        return $this->hasMany(Interview::class);
    }
}
