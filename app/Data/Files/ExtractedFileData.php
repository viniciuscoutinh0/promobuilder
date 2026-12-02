<?php

declare(strict_types=1);

namespace App\Data\Files;

/**
 * What the agent gets from a project file: a one-line summary for the prompt and, when the file has
 * text, its content in markdown (null for images and scanned PDFs, which go to the model as files).
 */
final readonly class ExtractedFileData
{
    public function __construct(
        public string $summary,
        public ?string $content,
    ) {}
}
