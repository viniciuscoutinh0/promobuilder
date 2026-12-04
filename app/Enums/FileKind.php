<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The kinds of project file a person can upload (docs/design.md, "Arquivos do projeto"). The accepted
 * extensions are the cases of FileType.
 */
enum FileKind: string
{
    case Spreadsheet = 'spreadsheet';
    case Document = 'document';
    case Presentation = 'presentation';
    case Pdf = 'pdf';
    case Image = 'image';

    public static function fromExtension(string $extension): ?self
    {
        return FileType::fromExtension($extension)?->kind();
    }

    /**
     * @return list<string>
     */
    public static function extensions(): array
    {
        return array_map(fn (FileType $type): string => $type->value, FileType::cases());
    }

    /**
     * What people may upload, as they call it: "Excel, Word, PowerPoint, PDF ou imagens".
     */
    public static function acceptedFormats(): string
    {
        $names = array_map(fn (self $kind): string => $kind->formatName(), self::cases());
        $last = array_pop($names);

        return implode(', ', $names).' ou '.$last;
    }

    /**
     * The `accept` attribute of a file input: ".xlsx,.xls,…".
     */
    public static function acceptAttribute(): string
    {
        return implode(',', array_map(fn (string $extension): string => '.'.$extension, self::extensions()));
    }

    public function label(): string
    {
        return match ($this) {
            self::Spreadsheet => 'Planilha',
            self::Document => 'Documento',
            self::Presentation => 'Apresentação',
            self::Pdf => 'PDF',
            self::Image => 'Imagem',
        };
    }

    /**
     * The format's name in "what you may upload" texts.
     */
    public function formatName(): string
    {
        return match ($this) {
            self::Spreadsheet => 'Excel',
            self::Document => 'Word',
            self::Presentation => 'PowerPoint',
            self::Pdf => 'PDF',
            self::Image => 'imagens',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Spreadsheet => 'table-cells',
            self::Document => 'document-text',
            self::Presentation => 'presentation-chart-bar',
            self::Pdf => 'document',
            self::Image => 'photo',
        };
    }
}
