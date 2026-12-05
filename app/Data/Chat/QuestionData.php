<?php

declare(strict_types=1);

namespace App\Data\Chat;

use App\Enums\QuestionType;

/**
 * One question of an interview round (ADR 0005), as the agent asked it and messages.questions stores it.
 */
final readonly class QuestionData
{
    /**
     * @param  list<QuestionOptionData>  $options
     */
    public function __construct(
        public string $id,
        public string $title,
        public QuestionType $type,
        public array $options,
    ) {}

    /**
     * The question numbered $number in its round, with ids q{n} and q{n}o{m}.
     *
     * @param  list<array{label: string, description: string, recommended: bool}>  $options
     */
    public static function numbered(int $number, string $title, QuestionType $type, array $options): self
    {
        $id = "q{$number}";

        return new self($id, $title, $type, array_map(
            fn (array $option, int $index): QuestionOptionData => new QuestionOptionData($id.'o'.($index + 1), $option['label'], $option['description'], $option['recommended']),
            $options,
            array_keys($options),
        ));
    }

    /**
     * @param  array{id: string, title: string, type: string, options: list<array{id: string, label: string, description?: string, recommended?: bool}>}  $stored
     */
    public static function fromArray(array $stored): self
    {
        return new self(
            $stored['id'],
            $stored['title'],
            QuestionType::from($stored['type']),
            array_map(QuestionOptionData::fromArray(...), array_values($stored['options'])),
        );
    }

    /**
     * @return array{id: string, title: string, type: string, options: list<array{id: string, label: string, description: string, recommended: bool}>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'type' => $this->type->value,
            'options' => array_map(fn (QuestionOptionData $option): array => $option->toArray(), $this->options),
        ];
    }

    /**
     * @return list<string>
     */
    public function optionIds(): array
    {
        return array_map(fn (QuestionOptionData $option): string => $option->id, $this->options);
    }

    /**
     * What a person who agrees with every recommendation answers.
     */
    public function recommendedAnswer(): AnswerData
    {
        $ids = array_values(array_map(
            fn (QuestionOptionData $option): string => $option->id,
            array_filter($this->options, fn (QuestionOptionData $option): bool => $option->recommended),
        ));

        return new AnswerData($this->type === QuestionType::Single ? array_slice($ids, 0, 1) : $ids);
    }

    /**
     * The labels of the options an answer chose, in the question's order.
     *
     * @return list<string>
     */
    public function chosenLabels(AnswerData $answer): array
    {
        return array_values(array_map(
            fn (QuestionOptionData $option): string => $option->label,
            array_filter($this->options, fn (QuestionOptionData $option): bool => in_array($option->id, $answer->options, true)),
        ));
    }
}
