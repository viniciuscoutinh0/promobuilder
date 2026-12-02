<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Enums\MessageStatus;
use App\Events\GenerationUpdated;
use App\Models\Message;
use Illuminate\Support\Facades\Cache;

/**
 * Stops an answer (docs/design.md, "Cancelar respostas e aprovar a spec"). A queued answer is
 * cancelled at once; a running one is flagged, and GenerateChange stops at its next stream event,
 * discarding the uncommitted edits.
 */
final readonly class CancelGeneration
{
    public function handle(Message $answer): bool
    {
        $cancelled = Message::query()
            ->whereKey($answer->id)
            ->whereIn('status', [MessageStatus::Pending->value, MessageStatus::Running->value])
            ->update(['status' => MessageStatus::Cancelled->value]);

        if ($cancelled === 0) {
            return false;
        }

        // The run polls this on every stream event: a cache read, not a database query.
        Cache::put($this->key($answer), true, now()->addHour());
        $answer->refresh();
        rescue(fn () => GenerationUpdated::dispatch($answer->project_id, $answer->id, MessageStatus::Cancelled, $answer->content));

        return true;
    }

    public function isRequested(Message $answer): bool
    {
        return Cache::has($this->key($answer));
    }

    private function key(Message $answer): string
    {
        return "generation:{$answer->id}:cancelled";
    }
}
