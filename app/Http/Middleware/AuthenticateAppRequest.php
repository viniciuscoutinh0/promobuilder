<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Apps\ResolvePreviewAppSession;
use App\Actions\Apps\ResolvePublishedAppSession;
use App\Data\Apps\AppContextData;
use App\Enums\HostKind;
use App\Exceptions\Apps\AppForbidden;
use App\Services\Auth\HostCookie;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gateway entry (/_api/* on the app host): only the app's own pages may call it, with a valid session.
 * The parameter is the HostKind value of the host the route lives on.
 */
final readonly class AuthenticateAppRequest
{
    /** Sent by the template SDK (resources/project-template/src/lib/promobuilder.ts) on every gateway call. */
    public const string CLIENT_HEADER = 'X-PromoBuilder';

    public const string CLIENT_HEADER_VALUE = '1';

    public function __construct(
        private ResolvePreviewAppSession $preview,
        private ResolvePublishedAppSession $published,
    ) {}

    public function handle(Request $request, Closure $next, string $host): Response
    {
        // Other apps live on sibling subdomains of the same site, so the cookie alone proves nothing.
        // The custom header forces a CORS preflight that the gateway never grants to another origin.
        $site = $request->headers->get('Sec-Fetch-Site');

        if ($request->headers->get(self::CLIENT_HEADER) !== self::CLIENT_HEADER_VALUE || ($site !== null && $site !== 'same-origin')) {
            throw AppForbidden::notFromApp();
        }

        $host = HostKind::from($host);
        $project = $host->findProject((string) $request->route($host->routeParameter())) ?? abort(404);
        $token = (string) $request->cookie(HostCookie::name($host));

        $context = match ($host) {
            HostKind::Preview => $this->preview->handle($project, $token),
            HostKind::App => $this->published->handle($project, $token),
        };

        $request->attributes->set(AppContextData::class, $context);

        return $next($request);
    }
}
