<?php

declare(strict_types=1);

namespace App\Exceptions\HouseData;

use App\Models\DbConnection;
use Illuminate\Database\QueryException;
use Throwable;

/**
 * A house database refused the connection or the query. The message names the connection only:
 * driver errors may carry hosts, logins or SQL, so they stay in the previous exception for the log.
 */
final class HouseDatabaseUnavailable extends HouseDataException
{
    /**
     * Keeps the driver error (PDOException) but not Laravel's QueryException around it, whose message
     * carries the SQL with the bindings, that is values typed by app users.
     */
    public static function for(DbConnection $connection, Throwable $previous): self
    {
        $cause = $previous instanceof QueryException ? $previous->getPrevious() : $previous;

        return new self("House database \"{$connection->name}\" failed to answer.", previous: $cause);
    }

    public static function inactive(DbConnection $connection): self
    {
        return new self("House database \"{$connection->name}\" is inactive.");
    }

    public static function driverNotAllowed(DbConnection $connection): self
    {
        return new self("House database \"{$connection->name}\" uses a driver allowed only in local and testing environments.");
    }
}
