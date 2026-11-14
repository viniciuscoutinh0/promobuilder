<?php

declare(strict_types=1);

namespace App\Http\Controllers\Publishing;

use App\Actions\Publishing\ExchangeAppCode;
use App\Actions\Publishing\ResolvePublishedBuild;
use App\Exceptions\Publishing\AppAccessDenied;
use App\Exceptions\Publishing\AppSessionInvalid;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Auth\HostCookie;
use App\Services\Publishing\AppUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Endpoints on a published app's host ({slug}.{apps_domain}). Nginx serves the published build and
 * asks /__pb/check (auth_request) before each file; on 401 or 403 it calls /__pb/login.
 */
final class PublishedAppController extends Controller
{
    public const string COOKIE = 'pb_app';

    /**
     * Header nginx sets on /__pb/login with the URI the user was opening.
     */
    public const string RETURN_HEADER = 'X-PB-Return';

    public function auth(Request $request, string $slug, ExchangeAppCode $exchange): RedirectResponse
    {
        $project = Project::query()->where('slug', $slug)->firstOrFail();

        try {
            $session = $exchange->handle($project, self::queryString($request, 'code', ''));
        } catch (AppSessionInvalid) {
            abort(403);
        }

        return redirect($session->path)->withCookie(cookie(
            name: HostCookie::name(self::COOKIE),
            value: $session->token,
            minutes: ExchangeAppCode::SESSION_MINUTES,
            path: '/',
            secure: HostCookie::secure() || $request->isSecure(),
            httpOnly: true,
            sameSite: 'lax',
        ));
    }

    public function check(Request $request, string $slug, ResolvePublishedBuild $resolve): Response
    {
        $project = Project::query()->where('slug', $slug)->first();

        if ($project === null) {
            return response()->noContent(403);
        }

        try {
            $version = $resolve->handle($project, (string) $request->cookie(HostCookie::name(self::COOKIE)));
        } catch (AppSessionInvalid) {
            return response()->noContent(401);
        } catch (AppAccessDenied) {
            return response()->noContent(403);
        }

        return response()->noContent()
            ->header('X-App-Project', $project->public_id)
            ->header('X-App-Version', (string) $version);
    }

    /**
     * The platform signs the user in (or explains why the app is closed) and comes back with a code.
     */
    public function login(Request $request, string $slug, AppUrl $urls): RedirectResponse
    {
        $project = Project::query()->where('slug', $slug)->firstOrFail();

        return redirect()->away($urls->signIn($project, (string) $request->headers->get(self::RETURN_HEADER, '/')));
    }

    /**
     * A query value as a string; "?code[]=x" arrives as an array and counts as missing.
     */
    private static function queryString(Request $request, string $key, string $default): string
    {
        $value = $request->query($key, $default);

        return is_string($value) ? $value : $default;
    }
}
