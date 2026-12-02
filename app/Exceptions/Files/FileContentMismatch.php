<?php

declare(strict_types=1);

namespace App\Exceptions\Files;

final class FileContentMismatch extends FilesException
{
    public static function for(string $name, string $mimeType): self
    {
        return new self("File [{$name}] holds [{$mimeType}], not what its extension says.");
    }
}
