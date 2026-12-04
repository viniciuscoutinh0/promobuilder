<?php

declare(strict_types=1);

namespace App\Exceptions\Publishing;

use App\Models\Version;

final class BuildNotPublishable extends PublishingException
{
    public static function for(Version $version): self
    {
        return new self("Version {$version->number} has no successful build to publish.");
    }
}
