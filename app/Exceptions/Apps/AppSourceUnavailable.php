<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

use Throwable;

final class AppSourceUnavailable extends AppException
{
    public static function because(string $name, Throwable $previous): self
    {
        return new self("The data source \"{$name}\" did not answer. Try again later.", previous: $previous);
    }

    public function status(): int
    {
        return 502;
    }

    public function errorCode(): string
    {
        return 'source_unavailable';
    }
}
