<?php

declare(strict_types=1);

namespace App\Exceptions\AppData;

final class InvalidSnapshot extends AppDataException
{
    public static function unexpectedObject(string $name): self
    {
        return new self("Unexpected object \"{$name}\" in snapshot.");
    }
}
