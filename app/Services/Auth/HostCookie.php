<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\HostKind;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The session cookie of a preview or app host. On https its name gets the "__Host-" prefix: the
 * browser then refuses the cookie when it carries a Domain attribute, so code of a sibling app
 * ({other}.apps.<domain>) cannot plant its own session on this host (cookie tossing).
 */
final readonly class HostCookie
{
    public static function name(HostKind $host): string
    {
        return self::secure() ? "__Host-{$host->cookieBaseName()}" : $host->cookieBaseName();
    }

    public static function make(HostKind $host, string $token, bool $secureRequest): Cookie
    {
        return self::build(self::name($host), $token, HostSessionStore::SESSION_MINUTES, $secureRequest);
    }

    /**
     * Clears the session cookie with the attributes it was set with: the browser keeps a "__Host-"
     * cookie unless the clearing one is Secure too.
     */
    public static function forget(HostKind $host, bool $secureRequest): Cookie
    {
        return self::build(self::name($host), '', -60 * 24 * 365, $secureRequest); // expired a year ago
    }

    /**
     * The random id that counts an anonymous visitor of a public app in Análises (ADR 0024). It names
     * nobody and the gateway never links it to rows.
     */
    public static function visitorName(): string
    {
        return self::secure() ? '__Host-pb_visitor' : 'pb_visitor';
    }

    public static function visitor(string $id, bool $secureRequest): Cookie
    {
        return self::build(self::visitorName(), $id, 60 * 24 * 365, $secureRequest);
    }

    private static function build(string $name, string $value, int $minutes, bool $secureRequest): Cookie
    {
        return cookie(
            name: $name,
            value: $value,
            minutes: $minutes,
            path: '/',
            secure: self::secure() || $secureRequest,
            httpOnly: true,
            sameSite: 'lax',
        );
    }

    /**
     * TLS ends at the proxy: trust APP_URL's scheme, not the request seen by PHP.
     */
    private static function secure(): bool
    {
        return str_starts_with((string) config('app.url'), 'https://');
    }
}
