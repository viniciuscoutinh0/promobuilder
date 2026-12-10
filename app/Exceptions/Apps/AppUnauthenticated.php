<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppUnauthenticated extends AppException
{
    public static function sessionMissing(): self
    {
        return new self('The app session is missing, expired or belongs to another project. Reload the app.');
    }

    public static function exportTokenInvalid(): self
    {
        return new self('The export token is missing, expired or belongs to another project.');
    }

    public function status(): int
    {
        return 401;
    }

    public function errorCode(): string
    {
        return 'unauthenticated';
    }
}
