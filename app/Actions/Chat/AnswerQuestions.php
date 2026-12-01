<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Ai\Interview\RoundText;
use App\Enums\MessageKind;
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
     * @param  array<string, array{options?: mixed, other?: mixed}>  $answers  By question id.
     * @return Message The pending answer of the agent.
     */
    public function handle(Message $round, User $user, array $answers): Message
    {
        $project = $round->project()->firstOrFail();

        if ($this->openRound->handle($project)?->id !== $round->id) {
            throw InvalidAnswers::because('the round is no longer open');
        }

        $normalized = [];
        foreach ((array) $round->questions as $question) {
            $normalized[$question['id']] = $this->answer($question, $answers[$question['id']] ?? null);
        }

        return $this->sendMessage->handle(
            $project,
            $user,
            RoundText::answers((array) $round->questions, $normalized),
            MessageKind::Answers,
            answers: $normalized,
            planMode: (bool) $round->plan_mode,
        );
    }

    /**
     * @param  array{id: string, title: string, type: string, options: list<array{id: string, label: string, description: string, recommended: bool}>}  $question
     * @return array{options: list<string>, other: string|null}
     */
    private function answer(array $question, mixed $answer): array
    {
        if (! is_array($answer)) {
            throw InvalidAnswers::because("question {$question['id']} has no answer");
        }

        $known = array_column($question['options'], 'id');
        $options = array_values(array_unique(array_map('strval', (array) ($answer['options'] ?? []))));
        $other = is_string($answer['other'] ?? null) && trim($answer['other']) !== '' ? trim($answer['other']) : null;

        if (array_diff($options, $known) !== []) {
            throw InvalidAnswers::because("question {$question['id']} has an unknown option");
        }

        $count = count($options) + ($other === null ? 0 : 1);

        if ($count === 0) {
            throw InvalidAnswers::because("question {$question['id']} has no answer");
        }

        if ($question['type'] === 'single' && $count > 1) {
            throw InvalidAnswers::because("question {$question['id']} takes one answer");
        }

        return ['options' => $options, 'other' => $other];
    }
}
