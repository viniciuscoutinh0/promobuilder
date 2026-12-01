<?php

declare(strict_types=1);

namespace App\Exceptions\HouseData;

use App\Models\Dataset;
use App\Models\NamedQuery;

final class DataSourceUnavailable extends HouseDataException
{
    public static function inactive(Dataset|NamedQuery $source): self
    {
        return new self("Data source \"{$source->name}\" is not active.");
    }
}
