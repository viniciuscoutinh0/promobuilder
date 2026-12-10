<?php

declare(strict_types=1);

namespace App\Enums;

use App\Services\Decks\DeckContract;

/**
 * The files a presentation exports to (ADR 0016), as the deck contract lists them.
 */
enum DeckExportFormat: string
{
    case Pptx = 'pptx';
    case Pdf = 'pdf';

    public function label(): string
    {
        return match ($this) {
            self::Pptx => '.pptx',
            self::Pdf => 'PDF',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Pptx => 'Editável no PowerPoint.',
            self::Pdf => 'Igual à tela.',
        };
    }

    public function mimeType(): string
    {
        return DeckContract::exportFormats()[$this->value];
    }
}
