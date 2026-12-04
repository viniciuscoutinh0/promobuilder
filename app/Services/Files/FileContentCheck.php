<?php

declare(strict_types=1);

namespace App\Services\Files;

use App\Enums\FileType;
use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * Whether an upload holds what its extension says (docs/design.md, "Arquivos do projeto"). The bytes
 * decide, not the name: a text file renamed to .png must not reach the model as an image, and any
 * zip renamed to .docx must not pass for a Word document.
 */
final readonly class FileContentCheck
{
    public function matches(UploadedFile $upload, FileType $type): bool
    {
        $mimeType = strtolower((string) $upload->getMimeType());

        if (in_array($mimeType, $type->mimeTypes(), true)) {
            return true;
        }

        // Some Office files read as a plain zip: for those the package itself is opened.
        $part = $type->officePart();

        return $part !== null
            && in_array($mimeType, ['application/zip', 'application/octet-stream'], true)
            && $this->holdsPart((string) $upload->getRealPath(), $part);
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
