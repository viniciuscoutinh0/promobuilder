<?php

declare(strict_types=1);

namespace App\Exceptions\Youtube;

use RuntimeException;

final class YoutubeUnavailable extends RuntimeException
{
    /**
     * No previous exception: a connection failure's message holds the request URL, key included.
     */
    public static function because(string $reason): self
    {
        return new self("YouTube search failed: {$reason}");
    }
}
