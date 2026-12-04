<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Data\Chat\ChatRequestData;
use App\Enums\MessageKind;
use App\Enums\SkillSource;
use App\Exceptions\Chat\ChatException;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Exceptions\Skills\TooManyMessageSkills;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use App\Queries\Chat\OpenQuestionRoundQuery;

/**
 * What the person typed in the chat. While the agent's round of questions is open, the text
 * answers it in free form, in the round's mode, and closes it.
 */
final readonly class SendTypedRequest
{
    public function __construct(
        private SendMessage $sendMessage,
        private OpenQuestionRoundQuery $openRound,
    ) {}

    /**
     * @param  list<int>  $attachments
     * @param  list<int>  $skills  Tagged now; answers without tags follow the last typed request's.
     * @return Message The pending answer.
     *
     * @throws ChatException
     * @throws SkillNotAvailable
     * @throws TooManyMessageSkills
     */
    public function handle(Project $project, User $user, string $content, bool $planMode, array $attachments = [], array $skills = []): Message
    {
        $round = $this->openRound->handle($project);

        $request = $round === null
            ? ChatRequestData::typed($content, $planMode, $attachments, $skills)
            : new ChatRequestData(
                $content,
                MessageKind::Answers,
                $skills === [] ? SkillSource::InheritLatest : SkillSource::Tagged,
                $skills,
                $attachments,
                (bool) $round->plan_mode,
            );

        return $this->sendMessage->handle($project, $user, $request);
    }
}
