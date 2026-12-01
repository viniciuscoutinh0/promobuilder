<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Database engines the house connections may use. SQLite exists for tests and local demos only.
 */
enum DbDriver: string
{
    case Sqlsrv = 'sqlsrv';
    case Sqlite = 'sqlite';

    public function label(): string
    {
        return match ($this) {
            self::Sqlsrv => 'SQL Server',
            self::Sqlite => 'SQLite (somente local)',
        };
    }

    /**
     * @return list<self>
     */
    public static function available(): array
    {
        return app()->environment('local', 'testing') ? self::cases() : [self::Sqlsrv];
    }
}
