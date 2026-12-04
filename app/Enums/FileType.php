<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Every extension a project file may have, with what each one means (docs/design.md, "Arquivos do
 * projeto"): its kind, the MIME types its bytes may read as, how it is read, and where it may go.
 * Adding an extension is one case here.
 */
enum FileType: string
{
    case Xlsx = 'xlsx';
    case Xls = 'xls';
    case Csv = 'csv';
    case Docx = 'docx';
    case Pptx = 'pptx';
    case Pdf = 'pdf';
    case Png = 'png';
    case Jpg = 'jpg';
    case Jpeg = 'jpeg';
    case Webp = 'webp';
    case Gif = 'gif';
    case Svg = 'svg';

    public static function fromExtension(string $extension): ?self
    {
        return self::tryFrom(strtolower($extension));
    }

    /**
     * The accepted type that replaces an old Office extension (`.doc`, `.ppt`): the person saves the
     * file in the new format and uploads it again.
     */
    public static function replacing(string $extension): ?self
    {
        return match (strtolower($extension)) {
            'doc' => self::Docx,
            'ppt' => self::Pptx,
            default => null,
        };
    }

    public function kind(): FileKind
    {
        return match ($this) {
            self::Xlsx, self::Xls, self::Csv => FileKind::Spreadsheet,
            self::Docx => FileKind::Document,
            self::Pptx => FileKind::Presentation,
            self::Pdf => FileKind::Pdf,
            self::Png, self::Jpg, self::Jpeg, self::Webp, self::Gif, self::Svg => FileKind::Image,
        };
    }

    /**
     * MIME types read from the bytes that this type accepts.
     *
     * @return list<string>
     */
    public function mimeTypes(): array
    {
        return match ($this) {
            self::Csv => ['text/plain', 'text/csv', 'application/csv'],
            self::Xls => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/cdfv2', 'application/octet-stream'],
            self::Xlsx => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            self::Docx => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            self::Pptx => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
            self::Pdf => ['application/pdf'],
            self::Png => ['image/png'],
            self::Jpg, self::Jpeg => ['image/jpeg'],
            self::Webp => ['image/webp'],
            self::Gif => ['image/gif'],
            self::Svg => ['image/svg+xml'],
        };
    }

    /**
     * The part every Office package of this type holds; null for a type that is not an Office package.
     */
    public function officePart(): ?string
    {
        return match ($this) {
            self::Xlsx => 'xl/workbook.xml',
            self::Docx => 'word/document.xml',
            self::Pptx => 'ppt/presentation.xml',
            default => null,
        };
    }

    /**
     * The PhpSpreadsheet reader for a spreadsheet; null for any other type.
     */
    public function spreadsheetReader(): ?string
    {
        return match ($this) {
            self::Csv => 'Csv',
            self::Xls => 'Xls',
            self::Xlsx => 'Xlsx',
            default => null,
        };
    }

    /**
     * SVG is markup: it can carry scripts, so it never goes to the model nor into the app's public folder.
     */
    public function isMarkup(): bool
    {
        return $this === self::Svg;
    }

    /**
     * Whether the model sees the file itself instead of its text: raster images, and PDFs without a
     * text layer. Markup never goes to the model (the provider rejects it too).
     */
    public function seenByModelAsFile(bool $hasText): bool
    {
        return match ($this->kind()) {
            FileKind::Image => ! $this->isMarkup(),
            FileKind::Pdf => ! $hasText,
            default => false,
        };
    }

    /**
     * Whether copy_upload_to_app may put the file in the app's public/ folder: raster images and PDFs.
     */
    public function copyableToApp(): bool
    {
        return in_array($this->kind(), [FileKind::Image, FileKind::Pdf], true) && ! $this->isMarkup();
    }

    /**
     * The extensions copy_upload_to_app takes, for its description: "PNG, JPG, …".
     */
    public static function copyableList(): string
    {
        return implode(', ', array_map(
            fn (self $type): string => strtoupper($type->value),
            array_values(array_filter(self::cases(), fn (self $type): bool => $type->copyableToApp())),
        ));
    }
}
