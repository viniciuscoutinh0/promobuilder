<?php

declare(strict_types=1);

namespace App\Exceptions\Routines;

final class RoutineNotFound extends RoutineException
{
    public static function named(string $name): self
    {
        return new self("The served version has no routine \"{$name}\".");
    }
}
