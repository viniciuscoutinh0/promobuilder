<?php

declare(strict_types=1);

namespace App\Enums;

enum Frequency: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::Daily => 'Todo dia',
            self::Weekly => 'Toda semana',
            self::Monthly => 'Todo mês',
        };
    }
}
