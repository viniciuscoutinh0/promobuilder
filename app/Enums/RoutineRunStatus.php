<?php

declare(strict_types=1);

namespace App\Enums;

enum RoutineRunStatus: string
{
    case Succeeded = 'succeeded';
    /** The read found no rows, so the actions did not run. */
    case Skipped = 'skipped';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Succeeded => 'Executada',
            self::Skipped => 'Sem linhas',
            self::Failed => 'Falhou',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Succeeded => 'green',
            self::Skipped => 'zinc',
            self::Failed => 'red',
        };
    }
}
