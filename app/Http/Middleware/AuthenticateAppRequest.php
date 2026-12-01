<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Apps\ResolvePreviewAppSession;
use App\Actions\Apps\ResolvePublishedAppSession;
use App\Data\Apps\AppContextData;
use App\Exceptions\Apps\AppForbidden;
use App\Http\Controllers\Preview\PreviewController;
use App\Http\Controllers\Publishing\PublishedAppController;
use App\Models\Project;
use App\Services\Auth\HostCookie;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gateway entry (/_api/* on the app host): only the app's own pages may call it, with a valid session.
 * Mode "preview" ({public_id}.{preview_domain}) or "published" ({slug}.{apps_domain}).
 */
final readonly class AuthenticateAppRequest
{
    public const string CLIENT_HEADER = 'X-PromoBuilder';

    public function __construct(
        private ResolvePreviewAppSession $preview,
        private ResolvePublishedAppSession $published,
    ) {}

    public function handle(Request $request, Closure $next, string $mode = 'preview'): Response
    {
        // Other apps live on sibling subdomains of the same site, so the cookie alone proves nothing.
        // The custom header forces a CORS preflight that the gateway never grants to another origin.
        $site = $request->headers->get('Sec-Fetch-Site');

        if ($request->headers->get(self::CLIENT_HEADER) !== '1' || ($site !== null && $site !== 'same-origin')) {
            throw AppForbidden::notFromApp();
        }

        $context = $mode === 'published'
            ? $this->published->handle(
                Project::query()->where('slug', (string) $request->route('slug'))->firstOrFail(),
                (string) $request->cookie(HostCookie::name(PublishedAppController::COOKIE)),
            )
            : $this->preview->handle(
                Project::query()->where('public_id', (string) $request->route('publicId'))->firstOrFail(),
                (string) $request->cookie(HostCookie::name(PreviewController::COOKIE)),
            );

        $request->attributes->set(AppContextData::class, $context);

        return $next($request);
    }
}
