<?php

declare(strict_types=1);

namespace App\Exceptions\HouseData;

use App\Models\Dataset;
use App\Models\NamedQuery;

/** The step does not fit how the source is given to projects (ADR 0020). */
final class DataSourceAccessMismatch extends HouseDataException
{
    public static function needsNoRequest(Dataset|NamedQuery $source): self
    {
        return new self("Data source \"{$source->name}\" is not restricted: it needs no request.");
    }

    public static function notFree(Dataset|NamedQuery $source): self
    {
        return new self("Data source \"{$source->name}\" is not free: it needs an approval or is in every project already.");
    }
}
