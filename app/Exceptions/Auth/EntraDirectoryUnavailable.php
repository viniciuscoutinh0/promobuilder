<?php

declare(strict_types=1);

namespace App\Exceptions\Auth;

use Throwable;

final class EntraDirectoryUnavailable extends AuthException
{
    public static function because(Throwable $previous): self
    {
        return new self('Microsoft Graph did not answer: '.$previous->getMessage(), previous: $previous);
    }
}
