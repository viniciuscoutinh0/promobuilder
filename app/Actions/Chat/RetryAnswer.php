<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Data\Chat\ChatRequestData;
use App\Enums\MessageKind;
use App\Enums\SkillSource;
use App\Exceptions\Chat\ChatException;
use App\Models\Message;
use App\Models\User;
use App\Queries\Chat\PreviousRequestQuery;

/**
 * "Refazer o pedido": sends the typed request of an answer again, as a new request on top of the
 * current version.
 */
final readonly class RetryAnswer
{
    public function __construct(
        private SendMessage $sendMessage,
        private PreviousRequestQuery $previousRequest,
    ) {}

    /**
     * @return Message|null The pending answer, or null when the answer did not answer a typed request.
     *
     * @throws ChatException
     */
    public function handle(Message $answer, User $user): ?Message
    {
        $request = $this->previousRequest->handle($answer);

        if ($request?->kind !== MessageKind::Prompt) {
            return null;
        }

        return $this->sendMessage->handle($request->project()->firstOrFail(), $user, new ChatRequestData(
            $request->content,
            // The skills it had, even ones whoever retries could not pick.
            skillSource: SkillSource::Carried,
            skills: $request->skills ?? [],
            // Keep the mode of the request: a planning request redone in code mode would write SPEC.md and code.
            planMode: (bool) $request->plan_mode,
        ));
    }
}
