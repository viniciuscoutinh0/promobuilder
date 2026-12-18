<?php

declare(strict_types=1);

namespace App\Http\Controllers\Publishing;

use App\Actions\Auth\ResolveExportGrant;
use App\Actions\Auth\ResolveServedBuild;
use App\Enums\HostKind;
use App\Exceptions\Apps\AppException;
use App\Exceptions\Auth\HostAccessDenied;
use App\Exceptions\Auth\HostSessionInvalid;
use App\Services\Auth\ExportTokens;
use App\Services\Auth\HostCookie;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Endpoints on a published app's host ({slug}.{apps_domain}). Nginx serves the published build and
 * asks /__pb/check (auth_request) before each file; on 401 or 403 it calls /__pb/login.
 */
final class PublishedAppController
{
    /**
     * Header nginx sets on /__pb/login with the URI the user was opening.
     */
    public const string RETURN_HEADER = 'X-PB-Return';

    /**
     * Headers of /__pb/check naming the build folder nginx serves: builds/{project}/live/{version}.
     */
    public const string PROJECT_HEADER = 'X-App-Project';

    public const string VERSION_HEADER = 'X-App-Version';

    public function check(Request $request, string $slug, ResolveServedBuild $resolve, ResolveExportGrant $resolveExport): Response
    {
        // 403, not 404: nginx then sends the user to the platform, which explains what is missing.
        $project = HostKind::App->findProject($slug);

        if ($project === null) {
            return response()->noContent(403);
        }

        $exportToken = ExportTokens::fromRequest($request);

        try {
            // The exporter (ADR 0016): only nginx's internal export port passes its header on.
            $version = $exportToken !== null
                ? $resolveExport->handle($project, $exportToken)->version->number
                : $resolve->handle(HostKind::App, $project, (string) $request->cookie(HostCookie::name(HostKind::App)));
        } catch (HostSessionInvalid) {
            return response()->noContent(401);
        } catch (HostAccessDenied) {
            return response()->noContent(403);
        } catch (AppException $exception) {
            return response()->noContent($exception->status());
        }

        if ($version === null) {
            return response()->noContent(403);
        }

        return response()->noContent()
            ->header(self::PROJECT_HEADER, $project->public_id)
            ->header(self::VERSION_HEADER, (string) $version);
    }

    /**
     * The platform signs the user in (or explains why the app is closed) and comes back with a code.
     */
    public function login(Request $request, string $slug): RedirectResponse
    {
        $project = HostKind::App->findProject($slug) ?? abort(404);
        // nginx names the page in a header; pb.auth.signIn() on a public app (ADR 0024) in the query.
        // IssueHostCode keeps only a local path either way.
        $return = $request->query('return');
        $path = is_string($return) ? $return : (string) $request->headers->get(self::RETURN_HEADER, '/');

        // The platform's own address: route() here would build it on the app's host.
        return redirect()->away(rtrim((string) config('app.url'), '/').route('apps.open', ['project' => $project->slug, 'path' => $path], absolute: false));
    }
}
