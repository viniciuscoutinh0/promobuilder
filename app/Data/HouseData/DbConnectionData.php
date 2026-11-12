<?php

declare(strict_types=1);

namespace App\Data\HouseData;

use App\Enums\DbDriver;

final readonly class DbConnectionData
{
    public function __construct(
        public string $name,
        public DbDriver $driver,
        public string $host,
        public ?int $port,
        public string $database,
        public ?string $username,
        /** Null keeps the stored password. */
        public ?string $password,
        public bool $encrypt,
        public bool $trustServerCertificate,
        public bool $isActive,
    ) {}
}
