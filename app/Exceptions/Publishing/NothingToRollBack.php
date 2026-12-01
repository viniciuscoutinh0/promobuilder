<?php

declare(strict_types=1);

namespace App\Exceptions\Publishing;

final class NothingToRollBack extends PublishingException
{
    public static function noEarlierVersion(): self
    {
        return new self('No version was published before the one in production.');
    }
}
