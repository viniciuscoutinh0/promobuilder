<?php

declare(strict_types=1);

namespace App\Exceptions\Apps;

/**
 * app.config.json does not follow the platform's format. Reported in the build log for the agent.
 */
final class InvalidAppManifest extends AppException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'invalid_manifest';
    }
}
