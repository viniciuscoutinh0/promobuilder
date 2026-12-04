<?php

declare(strict_types=1);

namespace App\Queries\Chat;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\Message;
use Illuminate\Support\Collection;

/**
 * The conversation the agent remembers when it answers a request: the latest finished messages before
 * it, oldest first, without a cancelled answer and the request it left unanswered.
 */
final readonly class ChatHistoryQuery
{
    /**
     * @return Collection<int, Message>
     */
    public function handle(Message $request): Collection
    {
        $messages = Message::query()
            ->where('project_id', $request->project_id)
            ->where('id', '<', $request->id)
            ->whereIn('status', [MessageStatus::Completed->value, MessageStatus::Cancelled->value])
            ->latest('id')
            ->limit((int) config('promobuilder.history_messages'))
            ->get(['id', 'role', 'status', 'content', 'questions'])
            ->reverse()
            ->values();

        return $messages
            ->reject(fn (Message $message, int $index): bool => $message->status === MessageStatus::Cancelled
                || ($message->role === MessageRole::User && $messages->get($index + 1)?->status === MessageStatus::Cancelled))
            ->values()
            ->toBase();
    }
}
