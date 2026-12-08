<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The Laravel mail transports an admin can configure for the apps' emails (ADR 0012).
 */
enum MailDriver: string
{
    case Smtp = 'smtp';
    case Resend = 'resend';
    case Ses = 'ses';

    public function label(): string
    {
        return match ($this) {
            self::Smtp => 'SMTP',
            self::Resend => 'Resend',
            self::Ses => 'Amazon SES',
        };
    }

    public function secretLabel(): string
    {
        return match ($this) {
            self::Smtp => 'Senha',
            self::Resend => 'Chave da API',
            self::Ses => 'Secret access key',
        };
    }

    public function usesHost(): bool
    {
        return $this === self::Smtp;
    }

    /**
     * An access key id with its region, as AWS asks.
     */
    public function usesAccessKey(): bool
    {
        return $this === self::Ses;
    }

    /**
     * An SMTP relay inside the network may take no password.
     */
    public function requiresSecret(): bool
    {
        return $this !== self::Smtp;
    }
}
