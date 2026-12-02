<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Actions\Versions\RecordVersion;
use App\Enums\MessageStatus;
use App\Enums\SpecDraftState;
use App\Enums\VersionSource;
use App\Exceptions\Chat\GenerationInProgress;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use App\Models\Version;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes an approved spec draft as the project's SPEC.md, in the "Spec do app" version (ADR 0006).
 */
final readonly class ApproveSpecDraft
{
    public function __construct(
        private ProjectWorkspace $workspace,
        private RecordVersion $recordVersion,
    ) {}

    /**
     * @return Version|null Null when SPEC.md already had this text.
     *
     * @throws GenerationInProgress
     */
    public function handle(Message $draft, User $user): ?Version
    {
        $project = $draft->project()->firstOrFail();

        return DB::transaction(function () use ($draft, $project, $user): ?Version {
            // Same project row lock as SendMessage and SaveFileEdit.
            Project::query()->whereKey($project->id)->lockForUpdate()->first(['id']);

            $running = $project->messages()
                ->whereIn('status', [MessageStatus::Pending->value, MessageStatus::Running->value])
                ->exists();

            if ($running) {
                throw GenerationInProgress::for($project);
            }

            try {
                $this->workspace->writeFile($project, 'SPEC.md', (string) $draft->spec_draft);
                $sha = $this->workspace->commit($project, 'Spec do app');
            } catch (Throwable $exception) {
                $this->workspace->discardChanges($project);

                throw $exception;
            }

            $draft->update(['spec_state' => SpecDraftState::Approved]);

            return $sha === null ? null : $this->recordVersion->handle($project, $sha, VersionSource::Chat, 'Spec do app', $user, $draft->id);
        });
    }
}
