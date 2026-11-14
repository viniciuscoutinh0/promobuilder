<?php

declare(strict_types=1);

namespace App\Services\Auth;

/**
 * Name of the session cookie on a preview or app host. On https it gets the "__Host-" prefix: the
 * browser then refuses the cookie when it carries a Domain attribute, so code of a sibling app
 * ({other}.apps.<domain>) cannot plant its own session on this host (cookie tossing).
 */
final readonly class HostCookie
{
    public static function name(string $base): string
    {
        return self::secure() ? "__Host-{$base}" : $base;
    }

    /**
     * TLS ends at the proxy: trust APP_URL's scheme, not the request seen by PHP.
     */
    public static function secure(): bool
    {
        return str_starts_with((string) config('app.url'), 'https://');
    }
}
