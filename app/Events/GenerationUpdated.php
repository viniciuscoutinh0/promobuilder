<?php

declare(strict_types=1);

namespace App\Events;

use App\Data\Chat\GenerationUpdateData;
use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Progress of an assistant answer, pushed to everyone watching the project.
 */
final class GenerationUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public const string NAME = 'generation.updated';

    /**
     * The Livewire listener of this event on the component's project.
     */
    public const string ON = ProjectChannel::LISTENER.self::NAME;

    public function __construct(
        public readonly int $projectId,
        public readonly GenerationUpdateData $update,
    ) {}

    /**
     * Live updates are best effort: a WebSocket outage must not fail the run, the stop or the
     * failure that sends them. The page reads the final state from the database anyway.
     */
    public static function send(Message $answer, ?string $content = null, ?string $activity = null): void
    {
        rescue(fn () => self::dispatch($answer->project_id, new GenerationUpdateData($answer->id, $answer->status, $content ?? $answer->content, $activity)));
    }

    public function broadcastOn(): PrivateChannel
    {
        return ProjectChannel::of($this->projectId);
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
