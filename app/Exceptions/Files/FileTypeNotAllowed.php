<?php

declare(strict_types=1);

namespace App\Exceptions\Files;

use App\Enums\UploadRefusal;

final class FileTypeNotAllowed extends UploadRefused
{
    public static function for(string $name): self
    {
        return new self("File [{$name}] is not a supported type.");
    }

    public function reason(): UploadRefusal
    {
        return UploadRefusal::TypeNotAllowed;
    }
}
