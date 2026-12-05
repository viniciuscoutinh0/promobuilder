<?php

declare(strict_types=1);

namespace App\Data\Chat;

/**
 * A person's answer to one question of a round: the options chosen and the free "Outro" text.
 */
final readonly class AnswerData
{
    /**
     * @param  list<string>  $options  Ids of the chosen options.
     */
    public function __construct(
        public array $options,
        public ?string $other = null,
    ) {}

    /**
     * @param  array{options?: list<string>, other?: string|null}  $stored
     */
    public static function fromArray(array $stored): self
    {
        return new self(array_values($stored['options'] ?? []), $stored['other'] ?? null);
    }

    /**
     * @return array{options: list<string>, other: string|null}
     */
    public function toArray(): array
    {
        return ['options' => $this->options, 'other' => $this->other];
    }

    public function count(): int
    {
        return count($this->options) + ($this->other === null ? 0 : 1);
    }
}
