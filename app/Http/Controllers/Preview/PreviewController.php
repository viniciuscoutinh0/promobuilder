<?php

declare(strict_types=1);

namespace App\Http\Controllers\Preview;

use App\Actions\Auth\ResolveServedBuild;
use App\Enums\HostKind;
use App\Exceptions\Auth\AuthException;
use App\Services\Auth\HostCookie;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * nginx auth_request of the preview host ({public_id}.{preview_domain}), before each built file.
 * No platform session or cookie exists on this host.
 */
final class PreviewController
{
    /**
     * Header of /__pb/check naming the build folder nginx serves: builds/{public_id}/{version}.
     */
    public const string VERSION_HEADER = 'X-Preview-Version';

    public function check(Request $request, string $publicId, ResolveServedBuild $resolve): Response
    {
        $project = HostKind::Preview->findProject($publicId) ?? abort(404);

        try {
            $version = $resolve->handle(HostKind::Preview, $project, (string) $request->cookie(HostCookie::name(HostKind::Preview)));
        } catch (AuthException) {
            return response()->noContent(401);
        }

        // 0 points nginx at a missing folder, which renders the "build in progress" page.
        return response()->noContent()->header(self::VERSION_HEADER, (string) ($version ?? 0));
    }
}
