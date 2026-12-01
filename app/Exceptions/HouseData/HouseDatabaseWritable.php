<?php

declare(strict_types=1);

namespace App\Exceptions\HouseData;

use App\Models\DbConnection;

/**
 * The login of a house connection can change data. The platform requires a read-only login.
 */
final class HouseDatabaseWritable extends HouseDataException
{
    /**
     * @param  list<string>  $permissions
     */
    public static function for(DbConnection $connection, array $permissions): self
    {
        return new self("O login da conexão \"{$connection->name}\" tem permissões de escrita: ".implode(', ', $permissions).'. Use um login somente leitura.');
    }
}
