<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Actions\Versions\CommitProjectChange;
use App\Enums\SpecDraftState;
use App\Enums\VersionSource;
use App\Exceptions\Chat\GenerationInProgress;
use App\Exceptions\Chat\SpecDraftNotPending;
use App\Models\Message;
use App\Models\User;
use App\Models\Version;
use App\Services\Workspace\ProjectSpec;

/**
 * Writes an approved spec draft as the project's SPEC.md, in the "Spec do app" version (ADR 0006).
 */
final readonly class ApproveSpecDraft
{
    private const string SUMMARY = 'Spec do app';

    public function __construct(
        private CommitProjectChange $commitChange,
        private ProjectSpec $spec,
    ) {}

    /**
     * @return Version|null Null when SPEC.md already had this text.
     *
     * @throws GenerationInProgress
     * @throws SpecDraftNotPending
     */
    public function handle(Message $draft, User $user): ?Version
    {
        $project = $draft->project()->firstOrFail();

        return $this->commitChange->handle(
            $project,
            $user,
            VersionSource::Spec,
            self::SUMMARY,
            self::SUMMARY,
            function () use ($draft, $project): void {
                // Read again under the lock: a second approval, or a discard, may have come first.
                $draft = Message::query()->whereKey($draft->id)->lockForUpdate()->firstOrFail();

                if ($draft->spec_state !== SpecDraftState::Pending) {
                    throw SpecDraftNotPending::for($draft);
                }

                $this->spec->write($project, (string) $draft->spec_draft);
                $draft->update(['spec_state' => SpecDraftState::Approved]);
            },
            messageId: $draft->id,
        );
    }
}
