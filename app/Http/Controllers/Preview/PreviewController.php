<?php

declare(strict_types=1);

namespace App\Http\Controllers\Preview;

use App\Actions\Preview\ExchangePreviewCode;
use App\Actions\Preview\ResolvePreviewVersion;
use App\Exceptions\Preview\PreviewAccessDenied;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\Auth\HostCookie;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Endpoints on the preview host ({public_id}.{preview_domain}). Nginx serves the built files and asks
 * /__pb/check (auth_request) before each one. No platform session or cookie exists on this host.
 */
final class PreviewController extends Controller
{
    public const string COOKIE = 'pb_preview';

    public function auth(Request $request, string $publicId, ExchangePreviewCode $exchange): RedirectResponse
    {
        $project = Project::query()->where('public_id', $publicId)->firstOrFail();

        try {
            $token = $exchange->handle($project, self::queryString($request, 'code', ''));
        } catch (PreviewAccessDenied) {
            abort(403);
        }

        return redirect('/')->withCookie(cookie(
            name: HostCookie::name(self::COOKIE),
            value: $token,
            minutes: ExchangePreviewCode::SESSION_MINUTES,
            path: '/',
            secure: HostCookie::secure() || $request->isSecure(),
            httpOnly: true,
            sameSite: 'lax',
        ));
    }

    public function check(Request $request, string $publicId, ResolvePreviewVersion $resolve): Response
    {
        $project = Project::query()->where('public_id', $publicId)->firstOrFail();

        try {
            $version = $resolve->handle($project, (string) $request->cookie(HostCookie::name(self::COOKIE)));
        } catch (PreviewAccessDenied) {
            return response()->noContent(401);
        }

        // 0 points nginx at a missing folder, which renders the "build in progress" page.
        return response()->noContent()->header('X-Preview-Version', (string) ($version ?? 0));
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
