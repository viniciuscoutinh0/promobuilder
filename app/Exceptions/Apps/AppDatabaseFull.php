<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

use Throwable;

final class AppDatabaseFull extends AppException
{
    public static function because(Throwable $previous): self
    {
        return new self('The app database reached its size limit. Ask the project owner to free space.', previous: $previous);
    }

    public function status(): int
    {
        return 507;
    }

    public function errorCode(): string
    {
        return 'database_full';
    }
}
