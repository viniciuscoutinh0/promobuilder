<?php

declare(strict_types=1);

namespace App\Actions\Visual;

use App\Actions\Versions\RecordVersion;
use App\Data\Visual\VisualTargetData;
use App\Enums\MessageStatus;
use App\Enums\VersionSource;
use App\Exceptions\Chat\GenerationInProgress;
use App\Exceptions\Visual\PreviewOutdated;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Services\Builder\BuilderClient;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\DB;
use Throwable;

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
        private RecordVersion $recordVersion,
    ) {}

    /**
     * @param  int  $pickedVersionId  Version the element was picked from: positions of other versions differ.
     * @return Version|null Null when the file did not change.
     */
    public function handle(Project $project, User $user, VisualTargetData $target, int $pickedVersionId, ?string $text, ?string $className): ?Version
    {
        // The builder call stays outside the project lock; the checks run again under it.
        $this->ensureIdle($project);
        $this->ensureCurrent->handle($project, $pickedVersionId);
        $source = $this->workspace->readFile($project, $target->path);
        $changed = $this->builder->applyVisualEdit($source, $target, $text, $className);

        if ($changed === $source) {
            return null;
        }

        return DB::transaction(function () use ($project, $user, $target, $pickedVersionId, $source, $changed): ?Version {
            // Same project row lock as SendMessage, RestoreVersion and SaveFileEdit.
            Project::query()->whereKey($project->id)->lockForUpdate()->first(['id']);

            $this->ensureIdle($project);

            // Code that moved while the builder worked would get an edit computed for the old code.
            $this->ensureCurrent->handle($project, $pickedVersionId);

            if ($this->workspace->readFile($project, $target->path) !== $source) {
                throw PreviewOutdated::for($project);
            }

            try {
                $this->workspace->writeFile($project, $target->path, $changed);
                $sha = $this->workspace->commit($project, "Visual edit: {$target->path}");
            } catch (Throwable $exception) {
                // Never leave bytes behind for the next commit to sweep up under another label.
                $this->workspace->discardChanges($project);

                throw $exception;
            }

            if ($sha === null) {
                return null;
            }

            return $this->recordVersion->handle($project, $sha, VersionSource::Visual, "Edição visual em {$target->path}", $user);
        });
    }

    private function ensureIdle(Project $project): void
    {
        $running = $project->messages()
            ->whereIn('status', [MessageStatus::Pending->value, MessageStatus::Running->value])
            ->exists();

        if ($running) {
            throw GenerationInProgress::for($project);
        }
    }
}
