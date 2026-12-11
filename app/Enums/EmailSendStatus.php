<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where an app's email is (ADR 0012).
 */
enum EmailSendStatus: string
{
    case Queued = 'queued';
    /** Handed to the provider by a run that has not recorded the outcome yet: never sent twice. */
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
    /** Checked again when its job ran, and the email or its recipients were no longer allowed. */
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Na fila',
            self::Sending => 'Enviando',
            self::Sent => 'Enviado',
            self::Failed => 'Falhou',
            self::Canceled => 'Cancelado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Queued, self::Sending => 'zinc',
            self::Sent => 'green',
            self::Failed => 'red',
            self::Canceled => 'amber',
        };
    }

    public function isFinal(): bool
    {
        return ! in_array($this, [self::Queued, self::Sending], true);
    }
}
