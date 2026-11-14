<?php

declare(strict_types=1);

namespace App\Exceptions\DesignTokens;

final class InvalidDesignTokens extends DesignTokensException
{
    public static function because(string $reason): self
    {
        return new self("Invalid design tokens: {$reason}");
    }
}
