<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\HostKind;
use App\Services\Auth\HostCookie;
use App\Services\Auth\HostSessionStore;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /__pb/logout on a preview or app host (pb.auth.signOut()): ends this browser's session on
 * the host. The platform login stays, so "Entrar" signs the person back in at once. POST, so a
 * link on another site cannot sign anyone out: the lax cookie only rides along same-site.
 */
final class HostLogoutController
{
    public function __invoke(Request $request, HostSessionStore $sessions): Response
    {
        $host = HostKind::from((string) $request->route('host'));
        $token = (string) $request->cookie(HostCookie::name($host));

        if ($token !== '') {
            $sessions->end($host, $token);
        }

        return response()->noContent()->withCookie(HostCookie::forget($host, $request->isSecure()));
    }
}
