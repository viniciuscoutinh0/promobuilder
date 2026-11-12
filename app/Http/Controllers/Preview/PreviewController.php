<?php

declare(strict_types=1);

namespace App\Http\Controllers\Preview;

use App\Actions\Preview\ExchangePreviewCode;
use App\Actions\Preview\ResolvePreviewVersion;
use App\Exceptions\Preview\PreviewAccessDenied;
use App\Http\Controllers\Controller;
use App\Models\Project;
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
            $token = $exchange->handle($project, (string) $request->query('code'));
        } catch (PreviewAccessDenied) {
            abort(403);
        }

        return redirect('/')->withCookie(cookie(
            name: self::COOKIE,
            value: $token,
            minutes: ExchangePreviewCode::SESSION_MINUTES,
            path: '/',
            secure: $request->isSecure(),
            httpOnly: true,
            sameSite: 'lax',
        ));
    }

    public function check(Request $request, string $publicId, ResolvePreviewVersion $resolve): Response
    {
        $project = Project::query()->where('public_id', $publicId)->firstOrFail();

        try {
            $version = $resolve->handle($project, (string) $request->cookie(self::COOKIE));
        } catch (PreviewAccessDenied) {
            return response()->noContent(401);
        }

        // 0 points nginx at a missing folder, which renders the "build in progress" page.
        return response()->noContent()->header('X-Preview-Version', (string) ($version ?? 0));
    }
}
