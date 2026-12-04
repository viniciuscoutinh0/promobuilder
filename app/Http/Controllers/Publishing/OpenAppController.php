<?php

declare(strict_types=1);

namespace App\Http\Controllers\Publishing;

use App\Actions\Auth\IssueHostCode;
use App\Enums\HostKind;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Sign-in hop to a published app: the platform session becomes a one-time code for the app's host.
 * A GET with a side effect (the code), but harmless: the code only goes to this app, for this user.
 */
final class OpenAppController
{
    public function __invoke(Request $request, Project $project, IssueHostCode $issue): RedirectResponse|Response
    {
        if ($project->published_version_id === null) {
            return response()->view('apps.unavailable', [
                'heading' => 'App indisponível',
                'message' => "O app {$project->name} ainda não foi publicado ou foi tirado do ar.",
            ], 404);
        }

        if (Gate::denies(HostKind::App->ability(), $project)) {
            return response()->view('apps.unavailable', [
                'heading' => 'Sem acesso',
                'message' => "Você não tem acesso ao app {$project->name}. Peça acesso ao dono do app.",
            ], 403);
        }

        // "?path[]=x" arrives as an array: fall back to the app's start page.
        $path = $request->query('path', '/');
        $code = $issue->handle(HostKind::App, $project, $request->user(), is_string($path) ? $path : '/');

        return redirect()->away(HostKind::App->entryUrl($project, $code));
    }
}
