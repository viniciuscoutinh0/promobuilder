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
     * Whether the contents (MIME type read from the bytes) are what the extension says. A text file
     * renamed to .png, or a page renamed to .pdf, is refused.
     */
    public function matchesContent(string $extension, string $mimeType): bool
    {
        $mimeType = strtolower($mimeType);
        $officeZip = ['application/zip', 'application/octet-stream'];

        return match (strtolower($extension)) {
            'csv' => in_array($mimeType, ['text/plain', 'text/csv', 'application/csv'], true),
            'xls' => in_array($mimeType, ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/cdfv2', 'application/octet-stream'], true),
            'xlsx' => $mimeType === 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' || in_array($mimeType, $officeZip, true),
            'docx' => $mimeType === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' || in_array($mimeType, $officeZip, true),
            'pptx' => $mimeType === 'application/vnd.openxmlformats-officedocument.presentationml.presentation' || in_array($mimeType, $officeZip, true),
            'pdf' => $mimeType === 'application/pdf',
            'svg' => $mimeType === 'image/svg+xml',
            'jpg', 'jpeg' => $mimeType === 'image/jpeg',
            default => $mimeType === 'image/'.strtolower($extension),
        };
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
