<?php

declare(strict_types=1);

namespace App\Services\Chat;

use App\Actions\Chat\FailStaleGenerations;
use App\Models\Message;
use Illuminate\Support\Facades\Cache;

/**
 * The person's request to stop a running answer (docs/design.md, "Cancelar respostas e aprovar a
 * spec"). The answer's Cancelled status is the record; this flag is how the run hears about it,
 * polled on every stream event, where a database query per event would cost too much. While it is
 * up, the project stays busy (EnsureProjectIdle): the run still writes until it notices.
 */
final readonly class CancellationSignal
{
    public function raise(Message $answer): void
    {
        // A run that died without clearing it is past its job's timeout by then.
        Cache::put($this->key($answer), true, now()->addMinutes(FailStaleGenerations::DEAD_AFTER_MINUTES));
    }

    public function raised(Message $answer): bool
    {
        return Cache::has($this->key($answer));
    }

    /**
     * The run is over: nothing polls the flag anymore.
     */
    public function clear(Message $answer): void
    {
        Cache::forget($this->key($answer));
    }

    private function key(Message $answer): string
    {
        return "generation:{$answer->id}:cancelled";
    }
}
