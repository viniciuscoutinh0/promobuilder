<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Chat\FailGeneration;
use App\Actions\Chat\GenerateChange;
use App\Models\Message;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * One agent run. Not retried: a second run would bill the model again and see half-made edits.
 */
final class GenerateChangeJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /**
     * A run still unfinished this long after it started is dead (FailStaleGenerations).
     */
    public const int TIMEOUT_SECONDS = 900;

    public int $timeout = self::TIMEOUT_SECONDS;

    public function __construct(
        public readonly int $promptId,
        public readonly int $answerId,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [];
    }

    public function handle(GenerateChange $action): void
    {
        $prompt = Message::query()->find($this->promptId);
        $answer = Message::query()->find($this->answerId);

        if ($prompt === null || $answer === null) {
            return;
        }

        $action->handle($prompt, $answer);
    }

    public function failed(Throwable $exception): void
    {
        $answer = Message::query()->find($this->answerId);

        if ($answer === null || $answer->status->isFinal()) {
            return;
        }

        app(FailGeneration::class)->handle($answer, 'Job failed: '.$exception->getMessage());
    }
}
