<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Creators start on the new project screen; everyone else on the projects shared with them.
 */
final class HomeController
{
    public function __invoke(Request $request): RedirectResponse
    {
        return redirect()->route($request->user()->can('create', Project::class) ? 'projects.create' : 'projects.index');
    }
}
