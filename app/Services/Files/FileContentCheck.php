<?php

declare(strict_types=1);

namespace App\Services\Files;

use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * Whether an upload holds what its extension says (docs/design.md, "Arquivos do projeto"). The bytes
 * decide, not the name: a text file renamed to .png must not reach the model as an image, and any
 * zip renamed to .docx must not pass for a Word document.
 */
final readonly class FileContentCheck
{
    /**
     * MIME types read from the bytes that each extension accepts.
     */
    private const array MIME_TYPES = [
        'csv' => ['text/plain', 'text/csv', 'application/csv'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/cdfv2', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'webp' => ['image/webp'],
        'gif' => ['image/gif'],
        'svg' => ['image/svg+xml'],
    ];

    /**
     * The part every Office package of that extension holds. Some Office files read as a plain zip,
     * so for those the package itself is opened.
     */
    private const array OFFICE_PARTS = [
        'xlsx' => 'xl/workbook.xml',
        'docx' => 'word/document.xml',
        'pptx' => 'ppt/presentation.xml',
    ];

    public function matches(UploadedFile $upload, string $extension): bool
    {
        $extension = strtolower($extension);
        $mimeType = strtolower((string) $upload->getMimeType());

        if (in_array($mimeType, self::MIME_TYPES[$extension] ?? [], true)) {
            return true;
        }

        return isset(self::OFFICE_PARTS[$extension])
            && in_array($mimeType, ['application/zip', 'application/octet-stream'], true)
            && $this->holdsPart((string) $upload->getRealPath(), self::OFFICE_PARTS[$extension]);
    }

    private function holdsPart(string $path, string $part): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $found = $zip->locateName($part) !== false;
        $zip->close();

        return $found;
    }
}
