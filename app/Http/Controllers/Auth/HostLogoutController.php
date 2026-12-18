<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\EndHostSession;
use App\Enums\HostKind;
use App\Http\Middleware\AuthenticateAppRequest;
use App\Services\Auth\HostCookie;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /__pb/logout on a preview or app host. Only the app's own code may call it (the gateway's
 * header rule): a sibling app is the same site, so the lax cookie alone does not keep it out.
 */
final class HostLogoutController
{
    public function __invoke(Request $request, EndHostSession $end): Response
    {
        $host = HostKind::from((string) $request->route('host'));
        $project = $host->findProject((string) $request->route($host->routeParameter())) ?? abort(404);

        abort_unless(AuthenticateAppRequest::fromApp($request), 403);

        $end->handle($host, $project, (string) $request->cookie(HostCookie::name($host)));

        return response()->noContent()->withCookie(HostCookie::forget($host, $request->isSecure()));
    }
}
