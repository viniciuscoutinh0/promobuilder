<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppResultTooLarge extends AppException
{
    public static function over(int $bytes): self
    {
        return new self("The query result is larger than {$bytes} bytes. Select fewer columns or rows.");
    }

    public function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'result_too_large';
    }
}
