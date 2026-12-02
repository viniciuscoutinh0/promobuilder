<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads an original project file: anyone who sees the project may (docs/design.md, "Arquivos do projeto").
 */
final class ProjectFileDownloadController extends Controller
{
    public function __invoke(Project $project, ProjectFile $file): StreamedResponse
    {
        Gate::authorize('view', $project);

        $disk = Storage::disk(config('promobuilder.files.disk'));
        abort_unless($disk->exists($file->path), 404);

        return $disk->download($file->path, $file->name);
    }
}
