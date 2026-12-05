<?php

declare(strict_types=1);

namespace App\Exceptions\Auth;

use App\Enums\HostKind;

/**
 * No session on a preview or app host: the code or the token is unknown, used, expired or belongs
 * to another project or kind of host.
 */
final class HostSessionInvalid extends AuthException
{
    public static function invalidCode(HostKind $host): self
    {
        return new self("Invalid, expired or already used {$host->value} code.");
    }

    public static function invalidToken(HostKind $host): self
    {
        return new self("Invalid or expired {$host->value} session.");
    }
}
