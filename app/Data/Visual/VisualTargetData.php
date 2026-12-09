<?php

declare(strict_types=1);

namespace App\Data\Visual;

/**
 * Element picked in the preview, from its data-src mark "src/file.tsx:line:column"
 * (line 1-based, column 0-based, as the builder's parser reports them), or a text of a deck slide,
 * from its data-deck-field mark: "src/deck.ts#slides.3.title" (ADR 0015).
 */
final readonly class VisualTargetData
{
    public const string DECK_FILE = 'src/deck.ts';

    private const string DECK_PATTERN = '#^src/deck\.ts\#([A-Za-z_][A-Za-z0-9_]{0,31}(?:\.(?:[A-Za-z_][A-Za-z0-9_]{0,31}|[0-9]{1,4})){0,8})$#';

    private const string PATTERN = '#^(src/(?:[A-Za-z0-9_@-][A-Za-z0-9_.@-]*/)*[A-Za-z0-9_@-][A-Za-z0-9_.@-]*\.[jt]sx):([1-9][0-9]{0,6}):([0-9]{1,6})$#';

    public function __construct(
        public string $path,
        public int $line,
        public int $column,
        /** Path of the text in the deck's object ("slides.3.title"); null for a JSX element. */
        public ?string $field = null,
    ) {}

    /**
     * Null for anything that is not a mark of a component file inside src/.
     */
    public static function fromSrc(string $src): ?self
    {
        if (preg_match(self::DECK_PATTERN, $src, $matches) === 1) {
            return new self(self::DECK_FILE, 0, 0, $matches[1]);
        }

        if (preg_match(self::PATTERN, $src, $matches) !== 1 || str_contains($matches[1], '..')) {
            return null;
        }

        return new self($matches[1], (int) $matches[2], (int) $matches[3]);
    }

    public function src(): string
    {
        return $this->field !== null ? "{$this->path}#{$this->field}" : "{$this->path}:{$this->line}:{$this->column}";
    }

    public function isDeckField(): bool
    {
        return $this->field !== null;
    }
}
