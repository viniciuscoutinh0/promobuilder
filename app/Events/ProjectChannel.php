<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;

/**
 * The private channel of a project, where everyone watching it hears about its answers and builds.
 * routes/channels.php authorizes PATTERN; Livewire components listen with an event's ON.
 */
final class ProjectChannel
{
    public const string PATTERN = 'projects.{project}';

    /**
     * Prefix of a Livewire #[On] listener on the channel of the component's $project.
     */
    public const string LISTENER = 'echo-private:projects.{project.id},.';

    public static function of(int $projectId): PrivateChannel
    {
        return new PrivateChannel("projects.{$projectId}");
    }
}
