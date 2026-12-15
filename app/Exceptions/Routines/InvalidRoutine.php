<?php

declare(strict_types=1);

namespace App\Exceptions\Routines;

/**
 * A file of the routines folder the build refuses; the message tells the agent what to fix.
 */
final class InvalidRoutine extends RoutineException
{
    public static function in(string $file, string $reason): self
    {
        return new self("{$file}: {$reason}");
    }
}
