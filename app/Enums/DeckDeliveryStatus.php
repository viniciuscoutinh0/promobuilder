<?php

declare(strict_types=1);

namespace App\Enums;

enum DeckDeliveryStatus: string
{
    case Pending = 'pending';
    /** Failed once and waits for its second try. */
    case Retrying = 'retrying';
    case Sent = 'sent';
    case Failed = 'failed';

    /**
     * On its way: a schedule has at most one delivery in these.
     *
     * @return list<self>
     */
    public static function inFlight(): array
    {
        return [self::Pending, self::Retrying];
    }

    public function isFinal(): bool
    {
        return ! in_array($this, self::inFlight(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Enviando',
            self::Retrying => 'Tentando de novo',
            self::Sent => 'Enviada',
            self::Failed => 'Falhou',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending, self::Retrying => 'zinc',
            self::Sent => 'green',
            self::Failed => 'red',
        };
    }
}
