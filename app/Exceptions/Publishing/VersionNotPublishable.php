<?php

declare(strict_types=1);

namespace App\Exceptions\Publishing;

use App\Models\Version;

final class VersionNotPublishable extends PublishingException
{
    public static function buildNotSucceeded(Version $version): self
    {
        return new self("Version {$version->number} has no successful build to publish.");
    }

    public static function migrationFailed(string $reason): self
    {
        return new self("The production database could not be migrated: {$reason}");
    }
}
