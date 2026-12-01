<?php

declare(strict_types=1);

namespace App\Events;

use App\Enums\BuildStatus;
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

    public function __construct(
        public readonly int $projectId,
        public readonly int $versionId,
        public readonly int $number,
        public readonly BuildStatus $buildStatus,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("projects.{$this->projectId}");
    }

    public function broadcastAs(): string
    {
        return 'version.updated';
    }

    /**
     * @return array{version_id: int, number: int, build_status: string}
     */
    public function broadcastWith(): array
    {
        return [
            'version_id' => $this->versionId,
            'number' => $this->number,
            'build_status' => $this->buildStatus->value,
        ];
    }
}
