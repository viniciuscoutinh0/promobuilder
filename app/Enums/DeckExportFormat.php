<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The files a presentation exports to (ADR 0016).
 */
enum DeckExportFormat: string
{
    case Pptx = 'pptx';
    case Pdf = 'pdf';

    public function mimeType(): string
    {
        return match ($this) {
            self::Pptx => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            self::Pdf => 'application/pdf',
        };
    }
}
