<?php

declare(strict_types=1);

namespace App\Events;

use App\Data\Projects\VersionUpdateData;
use App\Models\Version;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A version was created or its build changed state.
 */
final class VersionUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public const string NAME = 'version.updated';

    /**
     * The Livewire listener of this event on the component's project.
     */
    public const string ON = ProjectChannel::LISTENER.self::NAME;

    public function __construct(
        public readonly int $projectId,
        public readonly VersionUpdateData $update,
    ) {}

    /**
     * Best effort, like GenerationUpdated::send(): a WebSocket outage must not fail the build.
     */
    public static function send(Version $version): void
    {
        rescue(fn () => self::dispatch($version->project_id, new VersionUpdateData($version->id, $version->number, $version->build_status)));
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
     * @return array{version_id: int, number: int, build_status: string}
     */
    public function broadcastWith(): array
    {
        return $this->update->toPayload();
    }
}
