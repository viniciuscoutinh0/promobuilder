<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Enums\MessageStatus;
use App\Events\GenerationUpdated;
use App\Models\Message;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Support\Arr;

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
    /**
     * @param  array<string, mixed>  $columns  More of the answer to store with the failure.
     */
    public function handle(Message $answer, string $reason, ?string $content = null, array $columns = []): bool
    {
        $failed = Message::query()
            ->whereKey($answer->id)
            ->whereIn('status', MessageStatus::activeValues())
            ->update([...$this->stored($columns), 'status' => MessageStatus::Failed->value, 'error' => $reason, 'finished_at' => now()]);

        if ($failed === 0) {
            return false;
        }

        rescue(fn () => $this->workspace->discardChanges($answer->project()->firstOrFail()));

        $answer->refresh();
        GenerationUpdated::send($answer, $content);

        return true;
    }

    /**
     * The columns as the database keeps them: a query update skips the model's casts.
     *
     * @param  array<string, mixed>  $columns
     * @return array<string, mixed>
     */
    private function stored(array $columns): array
    {
        return Arr::only((new Message)->forceFill($columns)->getAttributes(), array_keys($columns));
    }
}
