<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Enums\MessageStatus;
use App\Events\GenerationUpdated;
use App\Models\Message;
use App\Services\Workspace\ProjectWorkspace;

/**
 * Closes an answer whose run failed or died (an agent error, a timeout, a crash) and cleans its edits.
 * Only an answer still pending or running fails: a stop that landed first keeps it cancelled.
 */
final readonly class FailGeneration
{
    public function __construct(private ProjectWorkspace $workspace) {}

    /**
     * @param  string|null  $content  The text streamed so far, for the watchers; defaults to the stored one.
     * @return bool Whether the answer was failed.
     */
    public function handle(Message $answer, string $reason, ?string $content = null): bool
    {
        $failed = Message::query()
            ->whereKey($answer->id)
            ->whereIn('status', MessageStatus::activeValues())
            ->update(['status' => MessageStatus::Failed->value, 'error' => $reason]);

        if ($failed === 0) {
            return false;
        }

        rescue(fn () => $this->workspace->discardChanges($answer->project()->firstOrFail()));

        $answer->refresh();
        GenerationUpdated::send($answer, $content);

        return true;
    }
}
