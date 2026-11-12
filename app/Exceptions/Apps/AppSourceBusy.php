<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

use Throwable;

final class AppSourceBusy extends AppException
{
    public static function because(string $name, Throwable $previous): self
    {
        return new self("The data source \"{$name}\" is busy. Try again in a few seconds.", previous: $previous);
    }

    public function status(): int
    {
        return 503;
    }

    public function errorCode(): string
    {
        return 'source_busy';
    }
}
