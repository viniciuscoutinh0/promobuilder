<?php

declare(strict_types=1);

namespace App\Http\Controllers\Projects;

use App\Models\Project;
use App\Services\Files\ProjectThumbnails;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The photo of the project's app on its card: anyone who sees the project may.
 */
final class ProjectThumbnailController
{
    public function __invoke(Project $project, ProjectThumbnails $thumbnails): StreamedResponse
    {
        Gate::authorize('view', $project);
        abort_if($thumbnails->version($project) === null, 404);

        return $thumbnails->response($project);
    }
}
