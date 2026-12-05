<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;
use Illuminate\Database\Eloquent\Builder;

/**
 * Fails answers stuck after their job died without calling failed() (worker killed, host
 * restart) or was never dispatched. Otherwise the project refuses every new prompt.
 */
final readonly class FailStaleGenerations
{
    /**
     * A running answer is dead this long after it started running (updated_at, set when the run
     * takes it): past the job's timeout, with a margin for the worker to report the timeout itself.
     */
    public const int DEAD_AFTER_MINUTES = GenerateChangeJob::TIMEOUT_SECONDS / 60 + 5;

    /**
     * How many runs a queued answer may wait behind. compose.yaml runs a single builder_worker
     * process, so a queued answer starts only after every job ahead of it, each up to the job's
     * timeout; reaping it sooner would fail requests that are still going to run.
     */
    private const int QUEUED_RUNS_AHEAD = 12;

    /**
     * A queued answer older than this was lost (its job never reached the queue or was dropped).
     */
    public const int LOST_AFTER_MINUTES = self::DEAD_AFTER_MINUTES * self::QUEUED_RUNS_AHEAD;

    public function __construct(private FailGeneration $failGeneration) {}

    /**
     * @param  int  $runningOlderThanMinutes  Age after which a running answer is dead.
     */
    public function handle(int $runningOlderThanMinutes = self::DEAD_AFTER_MINUTES): int
    {
        $stale = Message::query()
            ->where('role', MessageRole::Assistant->value)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $running) => $running
                    ->where('status', MessageStatus::Running->value)
                    ->where('updated_at', '<', now()->subMinutes($runningOlderThanMinutes)))
                ->orWhere(fn (Builder $queued) => $queued
                    ->where('status', MessageStatus::Pending->value)
                    ->where('updated_at', '<', now()->subMinutes(self::LOST_AFTER_MINUTES))))
            ->get();

        foreach ($stale as $answer) {
            $this->failGeneration->handle($answer, 'Generation timed out without finishing.');
        }

        return $stale->count();
    }
}
