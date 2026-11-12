<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Apps\ResolvePreviewAppSession;
use App\Data\Apps\AppContextData;
use App\Exceptions\Apps\AppForbidden;
use App\Http\Controllers\Preview\PreviewController;
use App\Models\Project;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gateway entry (/_api/* on the app host): only the app's own pages may call it, with a valid session.
 */
final readonly class AuthenticateAppRequest
{
    public const string CLIENT_HEADER = 'X-PromoBuilder';

    public function __construct(private ResolvePreviewAppSession $resolve) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Other apps live on sibling subdomains of the same site, so the cookie alone proves nothing.
        // The custom header forces a CORS preflight that the gateway never grants to another origin.
        $site = $request->headers->get('Sec-Fetch-Site');

        if ($request->headers->get(self::CLIENT_HEADER) !== '1' || ($site !== null && $site !== 'same-origin')) {
            throw AppForbidden::notFromApp();
        }

        $project = Project::query()->where('public_id', (string) $request->route('publicId'))->firstOrFail();

        $context = $this->resolve->handle($project, (string) $request->cookie(PreviewController::COOKIE));

        $request->attributes->set(AppContextData::class, $context);

        return $next($request);
    }
}
