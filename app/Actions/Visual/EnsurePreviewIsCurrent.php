<?php

declare(strict_types=1);

namespace App\Actions\Visual;

use App\Enums\BuildStatus;
use App\Exceptions\Visual\PreviewOutdated;
use App\Models\Project;

/**
 * Visual Edits locate elements by line and column of the code the preview was built from: they
 * only work while the preview shows the current version.
 */
final readonly class EnsurePreviewIsCurrent
{
    /**
     * @param  int|null  $pickedVersionId  Version id the element was picked from, when known.
     * @param  int|null  $previewNumber  Version number of the build the preview showed, when known.
     * @return int The current version id.
     */
    public function handle(Project $project, ?int $pickedVersionId = null, ?int $previewNumber = null): int
    {
        $currentId = Project::query()->whereKey($project->id)->value('current_version_id');
        $current = $currentId === null ? null : $project->versions()->whereKey($currentId)->first(['id', 'number', 'build_status']);

        $isCurrent = $current !== null
            && $current->build_status === BuildStatus::Succeeded
            && ($pickedVersionId === null || $pickedVersionId === $current->id)
            && ($previewNumber === null || $previewNumber === $current->number);

        if (! $isCurrent) {
            throw PreviewOutdated::for($project);
        }

        return $current->id;
    }
}
