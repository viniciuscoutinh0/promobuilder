<?php

declare(strict_types=1);

namespace App\Queries\Admin\Chats;

use App\Models\Message;
use Illuminate\Database\Eloquent\Collection;

/**
 * Every turn of a project's chat, oldest first: the history next to a turn's details.
 */
final readonly class ProjectTurnsQuery
{
    public function __construct(private ChatTurns $turns) {}

    /**
     * @return Collection<int, Message>
     */
    public function handle(int $projectId): Collection
    {
        return $this->turns->selectRow($this->turns->query())
            ->where('answers.project_id', $projectId)
            ->orderBy('answers.id')
            ->get();
    }
}
