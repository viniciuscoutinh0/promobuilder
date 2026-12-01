<?php

declare(strict_types=1);

namespace App\Exceptions\AppData;

/**
 * SQL written by the agent (migrations, project queries) that the platform does not accept.
 * The message goes to the build log, where the agent reads it to fix the file.
 */
final class InvalidAppSql extends AppDataException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
