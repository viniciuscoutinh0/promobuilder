<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Services\Files\ProjectFileStorage;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads an original project file: anyone who sees the project may (docs/design.md, "Arquivos do projeto").
 */
final class ProjectFileDownloadController extends Controller
{
    public function __invoke(Project $project, ProjectFile $file, ProjectFileStorage $storage): StreamedResponse
    {
        Gate::authorize('view', $project);
        abort_unless($storage->exists($file), 404);

        return $storage->download($file);
    }
}
