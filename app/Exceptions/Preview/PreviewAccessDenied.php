<?php

declare(strict_types=1);

namespace App\Exceptions\Preview;

final class PreviewAccessDenied extends PreviewException
{
    public static function invalidCode(): self
    {
        return new self('Preview code is invalid, expired or issued for another project.');
    }

    public static function invalidToken(): self
    {
        return new self('Preview session is invalid, expired or issued for another project.');
    }

    public static function notAllowed(): self
    {
        return new self('User may not view this project.');
    }
}
