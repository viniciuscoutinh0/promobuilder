<?php

declare(strict_types=1);

namespace App\Exceptions\Files;

final class FileTypeNotAllowed extends FilesException
{
    public static function for(string $name): self
    {
        return new self("File [{$name}] is not a supported type.");
    }
}
