<?php

declare(strict_types=1);

namespace App\Actions\Visual;

use App\Actions\Chat\EnsureProjectIdle;
use App\Actions\Versions\CommitProjectChange;
use App\Data\Visual\VisualTargetData;
use App\Enums\VersionSource;
use App\Exceptions\Visual\PreviewOutdated;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Services\Builder\BuilderClient;
use App\Services\Workspace\ProjectWorkspace;

/**
 * Text or classes of one element changed in the preview, without the AI: the builder rewrites the
 * element in the source, and the result is committed as a "visual" version and rebuilt.
 */
final readonly class ApplyVisualEdit
{
    public function __construct(
        private EnsurePreviewIsCurrent $ensureCurrent,
        private ProjectWorkspace $workspace,
        private BuilderClient $builder,
        private EnsureProjectIdle $ensureIdle,
        private CommitProjectChange $commitChange,
    ) {}

    /**
     * @param  int  $pickedVersionId  Version the element was picked from: positions of other versions differ.
     * @return Version|null Null when the file did not change.
     */
    public function handle(Project $project, User $user, VisualTargetData $target, int $pickedVersionId, ?string $text, ?string $className): ?Version
    {
        // The builder call stays outside the project lock; the checks run again under it.
        $this->ensureIdle->handle($project);
        $this->ensureCurrent->handle($project, $pickedVersionId);
        $source = $this->workspace->readFile($project, $target->path);
        $changed = $this->builder->applyVisualEdit($source, $target, $text, $className);

        if ($changed === $source) {
            return null;
        }

        return $this->commitChange->handle(
            $project,
            $user,
            VersionSource::Visual,
            "Visual edit: {$target->path}",
            "Edição visual em {$target->path}",
            function () use ($project, $target, $pickedVersionId, $source, $changed): void {
                // Code that moved while the builder worked would get an edit computed for the old code.
                $this->ensureCurrent->handle($project, $pickedVersionId);

                if ($this->workspace->readFile($project, $target->path) !== $source) {
                    throw PreviewOutdated::for($project);
                }

                $this->workspace->writeFile($project, $target->path, $changed);
            },
        );
    }
}
