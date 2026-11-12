<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppRecordTooLarge extends AppException
{
    public static function exceeds(int $limit): self
    {
        return new self("The record would exceed {$limit} bytes.");
    }

    public function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'invalid';
    }
}
