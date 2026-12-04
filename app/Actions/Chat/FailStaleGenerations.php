<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;

/**
 * Fails answers stuck in pending/running after their job died without calling failed()
 * (worker killed, host restart). Otherwise the project refuses every new prompt.
 */
final readonly class FailStaleGenerations
{
    /**
     * Past the job's timeout, with a margin for the worker to report the timeout itself.
     */
    public const int DEAD_AFTER_MINUTES = GenerateChangeJob::TIMEOUT_SECONDS / 60 + 5;

    public function __construct(private FailGeneration $failGeneration) {}

    public function handle(int $olderThanMinutes): int
    {
        $stale = Message::query()
            ->where('role', MessageRole::Assistant->value)
            ->whereIn('status', MessageStatus::activeValues())
            ->where('updated_at', '<', now()->subMinutes($olderThanMinutes))
            ->get();

        foreach ($stale as $answer) {
            $this->failGeneration->handle($answer, 'Generation timed out without finishing.');
        }

        return $stale->count();
    }
}
