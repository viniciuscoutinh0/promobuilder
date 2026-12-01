<?php

declare(strict_types=1);

namespace App\Data\Visual;

/**
 * Element picked in the preview, from its data-src mark "src/file.tsx:line:column"
 * (line 1-based, column 0-based, as the builder's parser reports them).
 */
final readonly class VisualTargetData
{
    private const string PATTERN = '#^(src/(?:[A-Za-z0-9_@-][A-Za-z0-9_.@-]*/)*[A-Za-z0-9_@-][A-Za-z0-9_.@-]*\.[jt]sx):([1-9][0-9]{0,6}):([0-9]{1,6})$#';

    public function __construct(
        public string $path,
        public int $line,
        public int $column,
    ) {}

    /**
     * Null for anything that is not a mark of a component file inside src/.
     */
    public static function fromSrc(string $src): ?self
    {
        if (preg_match(self::PATTERN, $src, $matches) !== 1 || str_contains($matches[1], '..')) {
            return null;
        }

        return new self($matches[1], (int) $matches[2], (int) $matches[3]);
    }

    public function src(): string
    {
        return "{$this->path}:{$this->line}:{$this->column}";
    }
}
