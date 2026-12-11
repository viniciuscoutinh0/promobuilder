<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Exceptions\Agent\ToolFailed;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Asks the person one interview question with options to click; the run ends and the answer comes
 * back as the next message.
 */
final class AskQuestion implements Tool
{
    use MapsToolErrors;

    public const string NAME = 'ask_question';

    public const int MIN_OPTIONS = 3;

    public const int MAX_OPTIONS = 5;

    /** @var array{question: string, options: list<string>}|null */
    public private(set) ?array $asked = null;

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return 'Ask the person one question with '.self::MIN_OPTIONS.' to '.self::MAX_OPTIONS.' short answer options, in Brazilian Portuguese, and end your turn. '
            .'The person clicks an option or writes their own answer.';
    }

    private function run(Request $request): string
    {
        if ($this->asked !== null) {
            throw ToolFailed::because('one question per turn. End your turn now.');
        }

        $question = trim((string) ($request['question'] ?? ''));
        $options = $request['options'] ?? null;

        if ($question === '' || ! is_array($options)) {
            throw ToolFailed::because('question and options are required.');
        }

        $options = array_values(array_unique(array_filter(array_map(fn (mixed $option): string => mb_substr(trim((string) $option), 0, 200), $options))));

        if (count($options) < self::MIN_OPTIONS || count($options) > self::MAX_OPTIONS) {
            throw ToolFailed::because('send between '.self::MIN_OPTIONS.' and '.self::MAX_OPTIONS.' different options.');
        }

        $this->asked = ['question' => $question, 'options' => $options];

        return 'Question shown to the person. End your turn now.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'question' => $schema->string()->description('One question, in Brazilian Portuguese.')->required(),
            'options' => $schema->array()->items($schema->string())->description('Short answers to click, in Brazilian Portuguese, covering the range of levels.')->required(),
        ];
    }
}
