<?php

declare(strict_types=1);

use App\Actions\Admin\HouseData\SaveDbConnection;
use App\Data\HouseData\DbConnectionData;
use App\Enums\DbDriver;
use App\Models\DbConnection;
use Illuminate\Support\Facades\DB;

function connectionData(array $overrides = []): DbConnectionData
{
    return new DbConnectionData(...[
        'name' => 'ERP',
        'driver' => DbDriver::Sqlsrv,
        'host' => 'sql01.internal',
        'port' => 1433,
        'database' => 'Erp',
        'username' => 'pb_ro',
        'password' => 's3cret',
        'encrypt' => true,
        'trustServerCertificate' => false,
        'isActive' => true,
        ...$overrides,
    ]);
}

it('stores the connection with the password encrypted', function (): void {
    $connection = app(SaveDbConnection::class)->handle(null, connectionData());

    expect($connection->refresh()->password)->toBe('s3cret')
        ->and(DB::table('db_connections')->value('password'))->not->toContain('s3cret')
        ->and($connection->toArray())->not->toHaveKey('password');
});

it('keeps the stored password when the edit leaves it blank', function (): void {
    $connection = DbConnection::factory()->create(['password' => 'old']);

    app(SaveDbConnection::class)->handle($connection, connectionData(['password' => null, 'host' => 'sql02.internal']));

    expect($connection->refresh())->password->toBe('old')->host->toBe('sql02.internal');
});
