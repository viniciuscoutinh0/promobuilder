<?php

declare(strict_types=1);

namespace App\Enums;

enum DeckDeliveryStatus: string
{
    case Pending = 'pending';
    /** Failed once: tries again after DeliverDeckJob::RETRY_MINUTES. */
    case Retrying = 'retrying';
    case Sent = 'sent';
    case Failed = 'failed';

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
