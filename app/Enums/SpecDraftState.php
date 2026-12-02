<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a spec draft of the planning mode stands (ADR 0006).
 */
enum SpecDraftState: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Discarded = 'discarded';
    case Superseded = 'superseded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Aguardando aprovação',
            self::Approved => 'Aprovada',
            self::Discarded => 'Descartada',
            self::Superseded => 'Substituída',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Approved => 'green',
            self::Discarded, self::Superseded => 'zinc',
        };
    }
}
