<?php

declare(strict_types=1);

namespace App\Enums;

enum RoutineTrigger: string
{
    case Schedule = 'schedule';
    /** "Executar agora" in Mais → Rotinas. */
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Schedule => 'Agendada',
            self::Manual => 'Manual',
        };
    }
}
