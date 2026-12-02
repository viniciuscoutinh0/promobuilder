<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Which of a person's projects the project grid shows.
 */
enum ProjectScope: string
{
    case All = 'all';
    case Mine = 'mine';
    case Shared = 'shared';

    public function label(): string
    {
        return match ($this) {
            self::All => 'Todos',
            self::Mine => 'Meus',
            self::Shared => 'Compartilhados comigo',
        };
    }
}
