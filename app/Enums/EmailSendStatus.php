<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where an app's email is (ADR 0012).
 */
enum EmailSendStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
    /** Checked again when its job ran, and the email or its recipients were no longer allowed. */
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Na fila',
            self::Sent => 'Enviado',
            self::Failed => 'Falhou',
            self::Canceled => 'Cancelado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Queued => 'zinc',
            self::Sent => 'green',
            self::Failed => 'red',
            self::Canceled => 'amber',
        };
    }

    public function isFinal(): bool
    {
        return $this !== self::Queued;
    }
}
