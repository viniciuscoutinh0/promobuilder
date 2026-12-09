<?php

declare(strict_types=1);

namespace App\Data\Visual;

use App\Enums\ProjectKind;
use App\Services\Decks\DeckContract;

/**
 * Element picked in the preview: a JSX element, from its data-src mark "src/file.tsx:line:column"
 * (line 1-based, column 0-based, as the builder's parser reports them), or a text of a deck slide,
 * from its data-deck-field mark "src/deck.ts#slides.3.title" (ADR 0015).
 */
final readonly class VisualTargetData
{
    private const string PATTERN = '#^(src/(?:[A-Za-z0-9_@-][A-Za-z0-9_.@-]*/)*[A-Za-z0-9_@-][A-Za-z0-9_.@-]*\.[jt]sx):([1-9][0-9]{0,6}):([0-9]{1,6})$#';

    private function __construct(
        public string $path,
        public ?int $line,
        public ?int $column,
        /** Path of the text in the deck's object ("slides.3.title"); null for a JSX element. */
        public ?string $field,
    ) {}

    /**
     * Null for anything that is not a mark of a component file inside src/, or of a deck field in
     * a presentation.
     */
    public static function fromSrc(string $src, ProjectKind $kind): ?self
    {
        if ($kind->hasDeckFields()) {
            $prefix = DeckContract::source().'#';

            if (str_starts_with($src, $prefix)) {
                $field = substr($src, strlen($prefix));

                return preg_match('#'.DeckContract::fieldPattern().'#', $field) === 1 ? new self(DeckContract::source(), null, null, $field) : null;
            }
        }

        if (preg_match(self::PATTERN, $src, $matches) !== 1 || str_contains($matches[1], '..')) {
            return null;
        }

        return new self($matches[1], (int) $matches[2], (int) $matches[3], null);
    }

    public function src(): string
    {
        return $this->field !== null ? "{$this->path}#{$this->field}" : "{$this->path}:{$this->line}:{$this->column}";
    }

    public function isDeckField(): bool
    {
        return $this->field !== null;
    }

    /**
     * Where the builder finds the target in the file's source.
     *
     * @return array{field: string}|array{line: int, column: int}
     */
    public function location(): array
    {
        return $this->field !== null ? ['field' => $this->field] : ['line' => (int) $this->line, 'column' => (int) $this->column];
    }
}
