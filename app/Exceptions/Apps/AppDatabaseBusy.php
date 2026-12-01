<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

use Throwable;

final class AppDatabaseBusy extends AppException
{
    public static function because(Throwable $previous): self
    {
        return new self('The app database is busy. Try again in a few seconds.', previous: $previous);
    }

    public function status(): int
    {
        return 503;
    }

    public function errorCode(): string
    {
        return 'database_busy';
    }
}
