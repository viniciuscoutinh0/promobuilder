<?php

declare(strict_types=1);

namespace App\Data\Chat;

final readonly class QuestionOptionData
{
    public function __construct(
        public string $id,
        public string $label,
        public string $description,
        public bool $recommended,
    ) {}

    /**
     * @param  array{id: string, label: string, description?: string, recommended?: bool}  $stored
     */
    public static function fromArray(array $stored): self
    {
        return new self($stored['id'], $stored['label'], $stored['description'] ?? '', (bool) ($stored['recommended'] ?? false));
    }

    /**
     * @return array{id: string, label: string, description: string, recommended: bool}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'label' => $this->label, 'description' => $this->description, 'recommended' => $this->recommended];
    }
}
