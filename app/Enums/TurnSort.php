<?php

declare(strict_types=1);

namespace App\Enums;

enum TurnSort: string
{
    case Recent = 'recent';
    case Cost = 'cost';

    public function label(): string
    {
        return match ($this) {
            self::Recent => 'Mais recentes',
            self::Cost => 'Mais caros',
        };
    }
}
