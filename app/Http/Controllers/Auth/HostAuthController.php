<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\ExchangeHostCode;
use App\Enums\HostKind;
use App\Exceptions\Auth\HostSessionInvalid;
use App\Services\Auth\HostCookie;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * /__pb/auth on a preview or app host: the one-time code from the platform becomes the host's
 * session cookie. The route's "host" default says which kind of host it is.
 */
final class HostAuthController
{
    public function __invoke(Request $request, ExchangeHostCode $exchange): RedirectResponse
    {
        $host = HostKind::from((string) $request->route('host'));
        $project = $host->findProject((string) $request->route($host->routeParameter())) ?? abort(404);

        // "?code[]=x" arrives as an array and counts as missing.
        $code = $request->query('code');

        try {
            $session = $exchange->handle($host, $project, is_string($code) ? $code : '');
        } catch (HostSessionInvalid) {
            abort(403);
        }

        return redirect($session->path)->withCookie(HostCookie::make($host, $session->token, $request->isSecure()));
    }
}
