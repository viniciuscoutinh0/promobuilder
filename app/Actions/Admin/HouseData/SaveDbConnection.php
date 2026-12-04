<?php

declare(strict_types=1);

namespace App\Actions\Admin\HouseData;

use App\Data\HouseData\DbConnectionData;
use App\Models\DbConnection;

final readonly class SaveDbConnection
{
    public function handle(?DbConnection $connection, DbConnectionData $data): DbConnection
    {
        $connection ??= new DbConnection;

        $connection->fill([
            'name' => $data->name,
            'driver' => $data->driver,
            'host' => $data->host,
            'port' => $data->port,
            'database' => $data->database,
            'username' => $data->username,
            'encrypt' => $data->encrypt,
            'trust_server_certificate' => $data->trustServerCertificate,
            'is_active' => $data->isActive,
        ]);

        if ($data->password !== null) {
            $connection->password = $data->password;
        }

        // A new updated_at drops HouseDatabase's cached source and column lists, even when only the password changed.
        $connection->updated_at = now();
        $connection->save();

        return $connection;
    }
}
