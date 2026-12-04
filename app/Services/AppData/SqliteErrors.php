<?php

declare(strict_types=1);

namespace App\Services\AppData;

use PDOException;

/**
 * What SQLite said, without PDO's "SQLSTATE[HY000]: General error: 1 " prefix: the text the agent
 * and the SDK read to fix their SQL.
 */
final class SqliteErrors
{
    public static function message(PDOException $exception): string
    {
        return (string) preg_replace('/^SQLSTATE\[\w+\]: [^:]+: \d+ /', '', $exception->getMessage());
    }
}
