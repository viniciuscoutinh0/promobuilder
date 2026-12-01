<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

use Throwable;

/**
 * The served code refers to a table or column the database no longer has (dropped by a migration
 * published later, then rolled back to older code). Publishing a version that matches fixes it.
 */
final class AppQueryOutOfDate extends AppException
{
    public static function because(string $reason, Throwable $previous): self
    {
        return new self("The app's code does not match its database: {$reason}", previous: $previous);
    }

    public function status(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'out_of_date';
    }
}
