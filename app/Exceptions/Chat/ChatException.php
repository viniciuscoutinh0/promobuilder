<?php

declare(strict_types=1);

namespace App\Exceptions\Chat;

use RuntimeException;

/**
 * A chat request the platform refuses. People see notice(); the message is for the logs.
 */
abstract class ChatException extends RuntimeException
{
    /**
     * What people see, in pt-BR.
     */
    abstract public function notice(): string;

    /**
     * Whether the person can do nothing about it now (no nakanos left), rather than wait or retry.
     */
    public function isBlocking(): bool
    {
        return false;
    }
}
