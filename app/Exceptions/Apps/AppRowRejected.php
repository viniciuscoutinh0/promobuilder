<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

use Throwable;

final class AppRowRejected extends AppException
{
    public static function because(string $reason, Throwable $previous): self
    {
        return new self($reason, previous: $previous);
    }

    public function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'constraint';
    }
}
