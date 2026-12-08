<?php

declare(strict_types=1);

namespace App\Data\Auth;

/**
 * The direct manager Entra gave at login: an email, none, or unknown when Graph did not answer.
 */
final readonly class EntraManagerData
{
    private function __construct(
        public bool $isKnown,
        public ?string $email,
    ) {}

    public static function known(?string $email): self
    {
        return new self(true, $email);
    }

    public static function unknown(): self
    {
        return new self(false, null);
    }
}
