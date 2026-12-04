<?php

declare(strict_types=1);

namespace App\Exceptions\AppData;

/**
 * A snapshot file holding something the platform never creates: it is not restored.
 */
final class InvalidSnapshot extends AppDataException
{
    public static function unexpectedObject(string $name): self
    {
        return new self("Unexpected object \"{$name}\" in snapshot.");
    }
}
