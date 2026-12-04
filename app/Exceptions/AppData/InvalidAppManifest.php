<?php

declare(strict_types=1);

namespace App\Exceptions\AppData;

/**
 * Reported in the build log for the agent.
 */
final class InvalidAppManifest extends AppDataException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
