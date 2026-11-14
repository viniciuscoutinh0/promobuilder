<?php

declare(strict_types=1);

namespace App\Exceptions\Visual;

/**
 * The builder could not read or change the element (not found, content built in code...).
 */
final class VisualEditUnsupported extends VisualEditException
{
    public string $reason = 'failed';

    public static function because(string $reason, string $message): self
    {
        $exception = new self($message);
        $exception->reason = $reason;

        return $exception;
    }
}
