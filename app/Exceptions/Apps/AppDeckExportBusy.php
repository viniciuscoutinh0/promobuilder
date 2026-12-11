<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

final class AppDeckExportBusy extends AppException
{
    public static function requested(): self
    {
        return new self('Another request is starting this export. Ask again in a moment.');
    }

    public static function tooMany(): self
    {
        return new self('Your other exports are still running. Ask again once they finish.');
    }

    public function status(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'busy';
    }
}
