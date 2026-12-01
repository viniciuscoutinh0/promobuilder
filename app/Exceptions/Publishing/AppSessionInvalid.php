<?php

declare(strict_types=1);

namespace App\Exceptions\Publishing;

final class AppSessionInvalid extends PublishingException
{
    public static function invalidCode(): self
    {
        return new self('App code is invalid, expired or issued for another app.');
    }

    public static function invalidToken(): self
    {
        return new self('App session is invalid, expired or issued for another app.');
    }
}
