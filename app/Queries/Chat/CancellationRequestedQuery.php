<?php

declare(strict_types=1);

namespace App\Queries\Chat;

use App\Models\Message;
use Illuminate\Support\Facades\Cache;

/**
 * Whether the person asked to stop an answer. A cache read, cheap enough for every stream event.
 */
final readonly class CancellationRequestedQuery
{
    public function handle(Message $answer): bool
    {
        return Cache::has($answer->cancellationKey());
    }
}
