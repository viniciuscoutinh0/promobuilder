<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Interview\Interview;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Asks the person a round of multiple choice questions (docs/design.md, "Entrevista e spec").
 * The round is shown as a questionnaire in the chat and the run ends: the answers come back as
 * the next request (ADR 0005).
 */
final readonly class AskQuestions implements Tool
{
    private const int MAX_QUESTIONS = 4;

    private const int MIN_OPTIONS = 2;

    private const int MAX_OPTIONS = 4;

    public function __construct(private Interview $interview) {}

    public function name(): string
    {
        return 'ask_questions';
    }

    public function description(): string
    {
        return 'Ask the person a round of 1 to 4 multiple choice questions before building, and stop. '
            .'Each question has 2 to 4 options with a short label and a one-line description; mark the option you recommend. '
            .'The person can always answer with free text too ("Outro"). Write questions and options in Brazilian Portuguese. '
            .'After calling it, end your turn: the answers arrive as the next message.';
    }

    public function handle(Request $request): string
    {
        if ($this->interview->asked()) {
            return 'Error: you already asked a round in this turn. End your turn now.';
        }

        $questions = $request['questions'] ?? null;

        if (! is_array($questions) || ! array_is_list($questions) || count($questions) < 1 || count($questions) > self::MAX_QUESTIONS) {
            return 'Error: send between 1 and '.self::MAX_QUESTIONS.' questions.';
        }

        $round = [];
        foreach ($questions as $index => $question) {
            $number = $index + 1;
            $parsed = is_array($question) ? $this->question($question, "q{$number}") : "question {$number} must be an object";

            if (is_string($parsed)) {
                return "Error: question {$number}: {$parsed}.";
            }

            $round[] = $parsed;
        }

        $this->interview->record($round);

        return 'Questions sent to the person. End your turn now with one short sentence; do not write files.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'questions' => $schema->array()->items($schema->object([
                'title' => $schema->string()->description('The question, in Brazilian Portuguese.')->required(),
                'type' => $schema->string()->enum(['single', 'multiple'])->description('single: one answer; multiple: any number of answers.')->required(),
                'options' => $schema->array()->items($schema->object([
                    'label' => $schema->string()->description('Short option title.')->required(),
                    'description' => $schema->string()->description('One line explaining the option and its consequence.')->required(),
                    'recommended' => $schema->boolean()->description('True for the option you recommend: exactly one in a single choice question, at least one in a multiple choice question.')->required(),
                ]))->required(),
            ]))->description('1 to 4 questions whose answers do not depend on each other.')->required(),
        ];
    }

    /**
     * @param  array<mixed>  $question
     * @return array{id: string, title: string, type: string, options: list<array{id: string, label: string, description: string, recommended: bool}>}|string
     */
    private function question(array $question, string $id): array|string
    {
        $title = trim((string) ($question['title'] ?? ''));
        $type = $question['type'] ?? null;
        $options = $question['options'] ?? null;

        if ($title === '') {
            return 'the title is empty';
        }

        if (! in_array($type, ['single', 'multiple'], true)) {
            return 'the type must be single or multiple';
        }

        if (! is_array($options) || ! array_is_list($options) || count($options) < self::MIN_OPTIONS || count($options) > self::MAX_OPTIONS) {
            return 'send between '.self::MIN_OPTIONS.' and '.self::MAX_OPTIONS.' options ("Outro" is added by the platform)';
        }

        $parsed = [];
        foreach ($options as $index => $option) {
            $label = trim((string) (is_array($option) ? ($option['label'] ?? '') : ''));

            if ($label === '') {
                return 'option '.($index + 1).' has no label';
            }

            $parsed[] = [
                'id' => $id.'o'.($index + 1),
                'label' => $label,
                'description' => trim((string) ($option['description'] ?? '')),
                'recommended' => (bool) ($option['recommended'] ?? false),
            ];
        }

        $recommended = count(array_filter($parsed, fn (array $option): bool => $option['recommended']));

        if ($recommended === 0) {
            return 'recommend at least one option';
        }

        if ($type === 'single' && $recommended > 1) {
            return 'a single choice question recommends exactly one option';
        }

        return ['id' => $id, 'title' => $title, 'type' => $type, 'options' => $parsed];
    }
}
