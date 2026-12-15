<?php

declare(strict_types=1);

use App\Models\Interview;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('interview.{uuid}', function ($user, string $uuid): bool {
    return Interview::where('uuid', $uuid)->exists();
});
