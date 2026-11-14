<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppTableReadOnly extends AppException
{
    public static function named(string $table): self
    {
        return new self("Table \"{$table}\" is read-only for the app.");
    }

    public function status(): int
    {
        return 403;
    }

    public function errorCode(): string
    {
        return 'read_only';
    }
}
