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
    private function __construct(string $message, public readonly array $permissions)
    {
        parent::__construct($message);
    }

    /**
     * @param  list<string>  $permissions
     */
    public static function for(DbConnection $connection, array $permissions): self
    {
        return new self("The login of connection \"{$connection->name}\" can write: ".implode(', ', $permissions).'. Use a read-only login.', $permissions);
    }
}
