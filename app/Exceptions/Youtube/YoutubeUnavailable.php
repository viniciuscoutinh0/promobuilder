<?php

declare(strict_types=1);

namespace App\Exceptions\Youtube;

use RuntimeException;
use Throwable;

final class YoutubeUnavailable extends RuntimeException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self("YouTube search failed: {$reason}", previous: $previous);
    }
}
