<?php

declare(strict_types=1);

namespace App\Exceptions\Files;

final class UnreadableFile extends FilesException
{
    public static function notOffice(): self
    {
        return new self('The file is not a valid Office file.');
    }

    public static function missingPart(string $entry): self
    {
        return new self("The file has no {$entry}.");
    }

    public static function tooLarge(string $what): self
    {
        return new self("The file is too large to read: {$what}.");
    }
}
