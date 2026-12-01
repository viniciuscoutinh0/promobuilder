<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Enums\MessageStatus;
use App\Events\GenerationUpdated;
use App\Models\Message;
use App\Services\Workspace\ProjectWorkspace;

/**
 * Closes an answer whose run died outside GenerateChange (timeout, crash) and cleans its edits.
 */
final readonly class FailGeneration
{
    public function __construct(private ProjectWorkspace $workspace) {}

    public function handle(Message $answer, string $reason): void
    {
        if ($answer->status->isFinal()) {
            return;
        }

        rescue(fn () => $this->workspace->discardChanges($answer->project()->firstOrFail()));

        $answer->update(['status' => MessageStatus::Failed, 'error' => $reason]);

        rescue(fn () => GenerationUpdated::dispatch($answer->project_id, $answer->id, $answer->status, $answer->content));
    }
}
