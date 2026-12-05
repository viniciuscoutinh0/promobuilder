<?php

declare(strict_types=1);

namespace App\Services\AppData;

use PDOException;

final class SqliteErrors
{
    public static function message(PDOException $exception): string
    {
        return (string) preg_replace('/^SQLSTATE\[\w+\]: [^:]+: \d+ /', '', $exception->getMessage());
    }
}
