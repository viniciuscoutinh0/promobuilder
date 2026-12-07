<?php

declare(strict_types=1);

namespace App\Queries\Admin\Chats;

use App\Models\Message;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * One turn of the admin's chat analysis, by its answer: the row of the list, with the text, the
 * activity and the catalog skills of the answer.
 */
final readonly class ChatTurnQuery
{
    public function __construct(private ChatTurns $turns) {}

    /**
     * @throws ModelNotFoundException<Message> When no answer of the agent has that id.
     */
    public function handle(int $answerId): Message
    {
        return $this->turns->selectRow($this->turns->query())
            ->addSelect(['answers.content', 'answers.error', 'answers.activity', 'answers.updated_at', 'requests.attachments as request_attachments', 'requests.created_at as request_created_at'])
            ->with('skillsUsed:id,title')
            ->where('answers.id', $answerId)
            ->firstOrFail();
    }
}
