<?php

declare(strict_types=1);

namespace App\Queries\Chat;

use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Models\Message;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;

/**
 * The last request a person sent before a message, optionally of one kind: the request an answer
 * answers, or the typed request an interview started from.
 */
final readonly class PreviousRequestQuery
{
    public function handle(Message $message, ?MessageKind $kind = null): ?Message
    {
        return $this->requests($message->project_id, $kind)->where('id', '<', $message->id)->first();
    }

    /**
     * The last request of the whole conversation: what a follow-up the platform sends goes on from.
     */
    public function latestIn(Project $project, ?MessageKind $kind = null): ?Message
    {
        return $this->requests($project->id, $kind)->first();
    }

    /**
     * @return Builder<Message>
     */
    private function requests(int $projectId, ?MessageKind $kind): Builder
    {
        return Message::query()
            ->where('project_id', $projectId)
            ->where('role', MessageRole::User->value)
            ->when($kind !== null, fn (Builder $query) => $query->where('kind', $kind->value))
            ->latest('id');
    }
}
