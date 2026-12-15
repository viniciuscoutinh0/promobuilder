<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a routine does with the rows it read (ADR 0022); the value is the key of the action.
 */
enum RoutineAction: string
{
    /** One email for the run, with the rows as a CSV when asked. */
    case Email = 'email';
    /** One row per row read. */
    case Insert = 'insert';
    /** Each row read, in the table the routine reads. */
    case Update = 'update';

    public function perRow(): bool
    {
        return $this !== self::Email;
    }
}
