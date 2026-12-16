<?php

declare(strict_types=1);

namespace App\Exceptions\Routines;

/**
 * A run that cannot go on; the message is kept in the run for the people of the project.
 */
final class RoutineFailed extends RoutineException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
