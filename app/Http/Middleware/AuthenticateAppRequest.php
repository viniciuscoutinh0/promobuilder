<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Apps\ResolveAppSession;
use App\Actions\Auth\ResolveExportGrant;
use App\Data\Apps\AppContextData;
use App\Enums\HostKind;
use App\Exceptions\Apps\AppForbidden;
use App\Services\Auth\ExportTokens;
use App\Services\Auth\HostCookie;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Who calls the gateway: the person of the host's session cookie or, on a published app, the person
 * of an export token (ADR 0016) on the routes RefuseExportToken lets through. The parameter is the
 * HostKind value of the host the route lives on.
 */
final readonly class AuthenticateAppRequest
{
    private const string CLIENT_HEADER = 'X-PromoBuilder';

    private const string CLIENT_HEADER_VALUE = '1';

    public function __construct(
        private ResolveAppSession $resolveSession,
        private ResolveExportGrant $resolveExport,
    ) {}

    /**
     * The app's own code sent it: a page of another site, or of a sibling app (same site, so its
     * lax cookie rides along), cannot add the header without the browser asking first.
     */
    public static function fromApp(Request $request): bool
    {
        $site = $request->headers->get('Sec-Fetch-Site');

        return $request->headers->get(self::CLIENT_HEADER) === self::CLIENT_HEADER_VALUE && ($site === null || $site === 'same-origin');
    }

    public function handle(Request $request, Closure $next, string $host): Response
    {
        // Other apps live on sibling subdomains of the same site, so the cookie alone proves nothing.
        // The custom header forces a CORS preflight that the gateway never grants to another origin.
        if (! self::fromApp($request)) {
            throw AppForbidden::notFromApp();
        }

        $host = HostKind::from($host);
        $project = $host->findProject((string) $request->route($host->routeParameter())) ?? abort(404);
        $exportToken = ExportTokens::fromRequest($request);

        if ($host === HostKind::App && $exportToken !== null) {
            $grant = $this->resolveExport->handle($project, $exportToken);
            $context = $this->resolveSession->forUser($host, $project, $grant->user, $grant->version);
        } else {
            $context = $this->resolveSession->handle($host, $project, (string) $request->cookie(HostCookie::name($host)));
        }

        $request->attributes->set(AppContextData::class, $context);

        return $next($request);
    }
}
