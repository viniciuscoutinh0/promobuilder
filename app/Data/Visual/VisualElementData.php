<?php

declare(strict_types=1);

namespace App\Data\Visual;

/**
 * What the builder reads from the source of a picked element: what can be edited without the AI.
 */
final readonly class VisualElementData
{
    public function __construct(
        public VisualTargetData $target,
        public string $tag,
        /** Static text of the element, null when its content is built in code. */
        public ?string $text,
        /** False when className is built in code (cn(...), variables). */
        public bool $classEditable,
        public ?string $className,
        public string $snippet,
        /** Version whose code the element was read from; edits must target the same one. */
        public ?int $versionId = null,
    ) {}

    public function forVersion(int $versionId): self
    {
        return new self($this->target, $this->tag, $this->text, $this->classEditable, $this->className, $this->snippet, $versionId);
    }

    /**
     * @param  array<string, mixed>  $element
     */
    public static function fromResponse(VisualTargetData $target, array $element): self
    {
        return new self(
            target: $target,
            tag: is_string($element['tag'] ?? null) ? $element['tag'] : '',
            text: is_string($element['text'] ?? null) ? $element['text'] : null,
            classEditable: ($element['classEditable'] ?? false) === true,
            className: is_string($element['className'] ?? null) ? $element['className'] : null,
            snippet: is_string($element['snippet'] ?? null) ? $element['snippet'] : '',
        );
    }
}
