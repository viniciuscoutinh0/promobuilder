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
}
