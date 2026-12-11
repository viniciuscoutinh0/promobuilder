<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How much a person knows about AI, as an assessment concludes it.
 */
enum AiLevel: string
{
    case Beginner = 'beginner';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';

    public function label(): string
    {
        return match ($this) {
            self::Beginner => 'Iniciante',
            self::Intermediate => 'Intermediário',
            self::Advanced => 'Avançado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Beginner => 'sky',
            self::Intermediate => 'amber',
            self::Advanced => 'green',
        };
    }
}
