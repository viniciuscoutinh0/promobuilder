<?php

declare(strict_types=1);

namespace App\Exceptions\Files;

use App\Enums\UploadRefusal;

final class FileContentMismatch extends UploadRefused
{
    public static function for(string $name, string $mimeType): self
    {
        return new self("File [{$name}] holds [{$mimeType}], not what its extension says.");
    }

    public function reason(): UploadRefusal
    {
        return UploadRefusal::ContentMismatch;
    }
}
