<?php

declare(strict_types=1);

namespace App\Exceptions\Emails;

use RuntimeException;

/**
 * A template of the emails folder the build refuses; the message tells the agent what to fix.
 */
final class InvalidEmailTemplate extends RuntimeException
{
    public static function in(string $file, string $reason): self
    {
        return new self("{$file}: {$reason}");
    }
}
