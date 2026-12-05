<?php

declare(strict_types=1);

namespace App\Services\Chat;

use App\Models\Message;
use Illuminate\Support\Facades\Cache;

/**
 * The person's request to stop a running answer (docs/design.md, "Cancelar respostas e aprovar a
 * spec"). The answer's Cancelled status is the record; this flag is how the run hears about it,
 * polled on every stream event, where a database query per event would cost too much.
 */
final readonly class CancellationSignal
{
    public function raise(Message $answer): void
    {
        Cache::put($this->key($answer), true, now()->addHour());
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
