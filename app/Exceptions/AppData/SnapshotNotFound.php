<?php

declare(strict_types=1);

namespace App\Exceptions\AppData;

final class SnapshotNotFound extends AppDataException
{
    public static function named(string $name): self
    {
        return new self("Snapshot \"{$name}\" does not exist.");
    }
}
