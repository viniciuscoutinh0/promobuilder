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
 * discarding the uncommitted edits.
 */
final readonly class CancelGeneration
{
    public function __construct(private CancellationSignal $signal) {}

    public function handle(Message $answer): bool
    {
        $cancelled = Message::query()
            ->whereKey($answer->id)
            ->whereIn('status', MessageStatus::activeValues())
            ->update(['status' => MessageStatus::Cancelled->value, 'finished_at' => now()]);

        if ($cancelled === 0) {
            return false;
        }

        $this->signal->raise($answer);
        $answer->refresh();
        GenerationUpdated::send($answer);

        return true;
    }
}
