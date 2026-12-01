<?php

declare(strict_types=1);

namespace App\Exceptions\HouseData;

use App\Models\DbConnection;

final class HouseDatabaseBusy extends HouseDataException
{
    public static function for(DbConnection $connection): self
    {
        return new self("House database \"{$connection->name}\" is at its concurrent query limit.");
    }
}
