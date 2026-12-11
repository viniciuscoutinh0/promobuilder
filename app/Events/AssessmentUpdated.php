<?php

declare(strict_types=1);

namespace App\Events;

use App\Data\Chat\GenerationUpdateData;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Progress of an assessment answer, pushed to its person only. routes/channels.php authorizes PATTERN.
 */
final class AssessmentUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public const string PATTERN = 'ai-assessments.{userId}';

    public const string NAME = 'assessment.updated';

    /** A Livewire #[On] listener on the channel of the component's $userId. */
    public const string ON = 'echo-private:'.self::PATTERN.',.'.self::NAME;

    public function __construct(
        public readonly int $userId,
        public readonly GenerationUpdateData $update,
    ) {}

    /**
     * Best effort, like GenerationUpdated: the page reads the final state from the database anyway.
     */
    public static function send(AiAssessment $assessment, AiAssessmentMessage $answer, ?string $content = null): void
    {
        rescue(fn () => self::dispatch($assessment->user_id, new GenerationUpdateData($answer->id, $answer->status, $content ?? $answer->content)));
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel(str_replace('{userId}', (string) $this->userId, self::PATTERN));
    }

    public function broadcastAs(): string
    {
        return self::NAME;
    }

    /**
     * @return array{message_id: int, status: string, content: string, activity: ?string}
     */
    public function broadcastWith(): array
    {
        return $this->update->toPayload();
    }
}
