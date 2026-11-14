<?php

declare(strict_types=1);

namespace App\Actions\Visual;

use App\Data\Visual\VisualElementData;
use App\Data\Visual\VisualTargetData;
use App\Models\Project;
use App\Services\Builder\BuilderClient;
use App\Services\Workspace\ProjectWorkspace;

/**
 * Reads the element picked in the preview from the project's current code.
 */
final readonly class InspectElement
{
    public function __construct(
        private EnsurePreviewIsCurrent $ensureCurrent,
        private ProjectWorkspace $workspace,
        private BuilderClient $builder,
    ) {}

    /**
     * @param  int  $previewNumber  Version number of the build the element was picked in.
     */
    public function handle(Project $project, VisualTargetData $target, int $previewNumber): VisualElementData
    {
        $versionId = $this->ensureCurrent->handle($project, previewNumber: $previewNumber);

        return $this->builder->inspectElement($this->workspace->readFile($project, $target->path), $target)->forVersion($versionId);
    }
}
