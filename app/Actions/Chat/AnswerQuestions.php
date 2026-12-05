<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Ai\Interview\RoundText;
use App\Data\Chat\AnswerData;
use App\Data\Chat\ChatRequestData;
use App\Data\Chat\QuestionData;
use App\Enums\MessageKind;
use App\Enums\QuestionType;
use App\Enums\SkillSource;
use App\Exceptions\Chat\InvalidAnswers;
use App\Models\Message;
use App\Models\User;
use App\Queries\Chat\OpenQuestionRoundQuery;

/**
 * Sends a person's answers to the agent's open round of questions as the next request
 * (docs/design.md, "Entrevista e spec"; ADR 0005).
 */
final readonly class AnswerQuestions
{
    public function __construct(
        private SendMessage $sendMessage,
        private OpenQuestionRoundQuery $openRound,
    ) {}

    /**
     * @param  array<string, mixed>  $answers  By question id, each {options?: list<string>, other?: string|null} as the questionnaire sends it.
     * @return Message The pending answer of the agent.
     */
    public function handle(Message $round, User $user, array $answers): Message
    {
        $project = $round->project()->firstOrFail();

        if ($this->openRound->handle($project)?->id !== $round->id) {
            throw InvalidAnswers::because('the round is no longer open');
        }

        $questions = $round->questions ?? [];
        $normalized = [];
        foreach ($questions as $question) {
            $normalized[$question->id] = $this->answer($question, $answers[$question->id] ?? null);
        }

        return $this->sendMessage->handle($project, $user, new ChatRequestData(
            RoundText::answers($questions, $normalized),
            MessageKind::Answers,
            SkillSource::InheritLatest,
            planMode: (bool) $round->plan_mode,
            answers: $normalized,
        ));
    }

    private function answer(QuestionData $question, mixed $answer): AnswerData
    {
        if (! is_array($answer)) {
            throw InvalidAnswers::because("question {$question->id} has no answer");
        }

        $options = array_values(array_unique(array_map('strval', (array) ($answer['options'] ?? []))));
        $other = is_string($answer['other'] ?? null) && trim($answer['other']) !== '' ? trim($answer['other']) : null;

        if ($other !== null && mb_strlen($other) > ChatRequestData::MAX_TEXT) {
            throw InvalidAnswers::because("question {$question->id} has an answer longer than ".ChatRequestData::MAX_TEXT.' characters');
        }

        if (array_diff($options, $question->optionIds()) !== []) {
            throw InvalidAnswers::because("question {$question->id} has an unknown option");
        }

        $normalized = new AnswerData($options, $other);

        if ($normalized->count() === 0) {
            throw InvalidAnswers::because("question {$question->id} has no answer");
        }

        if ($question->type === QuestionType::Single && $normalized->count() > 1) {
            throw InvalidAnswers::because("question {$question->id} takes one answer");
        }

        return $normalized;
    }
}
