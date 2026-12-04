<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Interview\Interview;
use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Data\Chat\InterviewData;
use App\Data\Chat\QuestionData;
use App\Enums\QuestionType;
use App\Exceptions\Agent\ToolFailed;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

/**
 * Asks the person a round of multiple choice questions (docs/design.md, "Entrevista e spec").
 * The round is shown as a questionnaire in the chat and the run ends: the answers come back as
 * the next request (ADR 0005).
 */
final readonly class AskQuestions implements AgentTool
{
    use MapsToolErrors;

    public const string NAME = 'ask_questions';

    public function __construct(private Interview $interview) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function activityLabel(array $arguments): string
    {
        return 'Preparando perguntas';
    }

    public function description(): string
    {
        return 'Ask the person a round of '.$this->questionRange().' multiple choice questions before building, and stop. '
            .'Each question has '.$this->optionRange().' options with a short label and a one-line description; mark the option you recommend. '
            .'The person can always answer with free text too ("Outro"). Write questions and options in Brazilian Portuguese. '
            .'After calling it, end your turn: the answers arrive as the next message.';
    }

    private function run(Request $request): string
    {
        if ($this->interview->asked()) {
            throw ToolFailed::because('you already asked a round in this turn. End your turn now.');
        }

        $questions = $request['questions'] ?? null;

        if (! is_array($questions) || ! array_is_list($questions) || count($questions) < 1 || count($questions) > InterviewData::MAX_QUESTIONS) {
            throw ToolFailed::because('send between 1 and '.InterviewData::MAX_QUESTIONS.' questions.');
        }

        $round = [];
        foreach ($questions as $index => $question) {
            $number = $index + 1;
            $parsed = is_array($question) ? $this->question($question, $number) : "question {$number} must be an object";

            if (is_string($parsed)) {
                throw ToolFailed::because("question {$number}: {$parsed}.");
            }

            $round[] = $parsed;
        }

        $this->interview->record($round);

        return 'Questions sent to the person. End your turn now with one short sentence; do not write files.';
    }

    public function schema(JsonSchema $schema): array
    {
        $types = array_map(fn (QuestionType $type): string => $type->value, QuestionType::cases());

        return [
            'questions' => $schema->array()->items($schema->object([
                'title' => $schema->string()->description('The question, in Brazilian Portuguese.')->required(),
                'type' => $schema->string()->enum($types)->description(QuestionType::Single->value.': one answer; '.QuestionType::Multiple->value.': any number of answers.')->required(),
                'options' => $schema->array()->items($schema->object([
                    'label' => $schema->string()->description('Short option title.')->required(),
                    'description' => $schema->string()->description('One line explaining the option and its consequence.')->required(),
                    'recommended' => $schema->boolean()->description('True for the option you recommend: exactly one in a single choice question, at least one in a multiple choice question.')->required(),
                ]))->required(),
            ]))->description(ucfirst($this->questionRange()).' questions whose answers do not depend on each other.')->required(),
        ];
    }

    private function questionRange(): string
    {
        return '1 to '.InterviewData::MAX_QUESTIONS;
    }

    private function optionRange(): string
    {
        return InterviewData::MIN_OPTIONS.' to '.InterviewData::MAX_OPTIONS;
    }

    /**
     * @param  array<mixed>  $question
     */
    private function question(array $question, int $number): QuestionData|string
    {
        $title = trim((string) ($question['title'] ?? ''));
        $type = QuestionType::tryFrom((string) ($question['type'] ?? ''));
        $options = $question['options'] ?? null;

        if ($title === '') {
            return 'the title is empty';
        }

        if ($type === null) {
            return 'the type must be '.QuestionType::Single->value.' or '.QuestionType::Multiple->value;
        }

        if (! is_array($options) || ! array_is_list($options) || count($options) < InterviewData::MIN_OPTIONS || count($options) > InterviewData::MAX_OPTIONS) {
            return 'send between '.InterviewData::MIN_OPTIONS.' and '.InterviewData::MAX_OPTIONS.' options ("Outro" is added by the platform)';
        }

        $parsed = [];
        foreach ($options as $index => $option) {
            $label = trim((string) (is_array($option) ? ($option['label'] ?? '') : ''));

            if ($label === '') {
                return 'option '.($index + 1).' has no label';
            }

            $parsed[] = [
                'label' => $label,
                'description' => trim((string) ($option['description'] ?? '')),
                'recommended' => (bool) ($option['recommended'] ?? false),
            ];
        }

        $recommended = count(array_filter($parsed, fn (array $option): bool => $option['recommended']));

        if ($recommended === 0) {
            return 'recommend at least one option';
        }

        if ($type === QuestionType::Single && $recommended > 1) {
            return 'a single choice question recommends exactly one option';
        }

        return QuestionData::numbered($number, $title, $type, $parsed);
    }
}
