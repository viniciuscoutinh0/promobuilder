<?php

declare(strict_types=1);

namespace App\Exceptions\Auth;

final class EntraNotConfigured extends AuthException
{
    public static function missingTenant(): self
    {
        return new self('AZURE_TENANT_ID is not configured; refusing to log in through the "common" tenant.');
    }
}
