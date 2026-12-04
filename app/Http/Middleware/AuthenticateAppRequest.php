<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Apps\ResolveAppSession;
use App\Data\Apps\AppContextData;
use App\Enums\HostKind;
use App\Exceptions\Apps\AppForbidden;
use App\Services\Auth\HostCookie;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The parameter is the HostKind value of the host the route lives on.
 */
final readonly class AuthenticateAppRequest
{
    private const string CLIENT_HEADER = 'X-PromoBuilder';

    private const string CLIENT_HEADER_VALUE = '1';

    public function __construct(private ResolveAppSession $resolveSession) {}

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

        $request->attributes->set(AppContextData::class, $this->resolveSession->handle($host, $project, $token));

        return $next($request);
    }
}
