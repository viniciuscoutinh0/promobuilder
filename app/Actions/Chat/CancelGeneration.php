<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Enums\MessageStatus;
use App\Events\GenerationUpdated;
use App\Models\Message;
use App\Services\Chat\CancellationSignal;

/**
 * Stops an answer (docs/design.md, "Cancelar respostas e aprovar a spec"). A queued answer is
 * cancelled at once; a running one is flagged, and GenerateChange stops at its next stream event,
 * discarding the uncommitted edits. Until the run clears the flag, the project stays busy
 * (EnsureProjectIdle).
 */
final readonly class CancelGeneration
{
    public function __construct(private CancellationSignal $signal) {}

    public function handle(Message $answer): bool
    {
        // A queued answer never starts (GenerateChange takes pending answers only), so no run
        // would ever clear a flag for it.
        $cancelled = $this->setCancelled($answer, MessageStatus::Pending) > 0
            || $this->cancelRunning($answer);

        if (! $cancelled) {
            return false;
        }

        $answer->refresh();
        GenerationUpdated::send($answer);

        return true;
    }

    private function cancelRunning(Message $answer): bool
    {
        // The flag goes up first: a project change between the two writes must already see the
        // project busy.
        $this->signal->raise($answer);

        if ($this->setCancelled($answer, MessageStatus::Running) > 0) {
            return true;
        }

        // Not running: the run ended before this stop, and its own clear may already have run.
        // A cancelled answer keeps the flag: an earlier stop raised it, and its run clears it.
        if ($answer->newQuery()->whereKey($answer->id)->value('status') !== MessageStatus::Cancelled) {
            $this->signal->clear($answer);
        }

        return false;
    }

    private function setCancelled(Message $answer, MessageStatus $from): int
    {
        return Message::query()
            ->whereKey($answer->id)
            ->where('status', $from->value)
            ->update(['status' => MessageStatus::Cancelled->value, 'finished_at' => now()]);
    }
}
