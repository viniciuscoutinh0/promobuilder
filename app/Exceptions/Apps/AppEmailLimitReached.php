<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppEmailLimitReached extends AppException
{
    public static function daily(int $limit): self
    {
        return new self("The project reached its limit of {$limit} emails today. Try again tomorrow.");
    }

    public static function perMinute(int $limit): self
    {
        return new self("Up to {$limit} emails per minute for each person. Try again in a minute.");
    }

    public function status(): int
    {
        return 429;
    }

    public function errorCode(): string
    {
        return 'email_limit';
    }
}
