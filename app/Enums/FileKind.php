<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The kinds of project file a person can upload (docs/design.md, "Arquivos do projeto").
 */
enum FileKind: string
{
    case Spreadsheet = 'spreadsheet';
    case Document = 'document';
    case Presentation = 'presentation';
    case Pdf = 'pdf';
    case Image = 'image';

    /**
     * Extensions accepted per kind. `.doc` and `.ppt` stay out: the person saves them in the new format.
     */
    private const array EXTENSIONS = [
        'spreadsheet' => ['xlsx', 'xls', 'csv'],
        'document' => ['docx'],
        'presentation' => ['pptx'],
        'pdf' => ['pdf'],
        'image' => ['png', 'jpg', 'jpeg', 'webp', 'gif', 'svg'],
    ];

    public static function fromExtension(string $extension): ?self
    {
        $extension = strtolower($extension);

        foreach (self::cases() as $kind) {
            if (in_array($extension, self::EXTENSIONS[$kind->value], true)) {
                return $kind;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function extensions(): array
    {
        return array_merge(...array_values(self::EXTENSIONS));
    }

    /**
     * SVG is markup: it can carry scripts, so it never goes to the model nor into the app's public folder.
     */
    public static function isVectorImage(string $extension): bool
    {
        return strtolower($extension) === 'svg';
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
