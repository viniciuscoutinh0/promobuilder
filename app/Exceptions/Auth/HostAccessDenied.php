<?php

declare(strict_types=1);

namespace App\Exceptions\Auth;

use App\Enums\HostKind;

/**
 * A valid session whose user may no longer use the host (lost access to the project or the app).
 */
final class HostAccessDenied extends AuthException
{
    public static function notAllowed(HostKind $host): self
    {
        return new self("The user may not open this {$host->value} host.");
    }
}
