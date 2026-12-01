<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Data\HouseData\DbConnectionData;
use App\Enums\DbDriver;
use App\Models\DbConnection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Form;

final class ConnectionForm extends Form
{
    #[Locked]
    public ?int $connectionId = null;

    public string $name = '';

    public string $driver = 'sqlsrv';

    public string $host = '';

    public ?int $port = 1433;

    public string $database = '';

    public string $username = '';

    /** Never filled from the database: blank on edit keeps the stored one. */
    public string $password = '';

    public bool $encrypt = true;

    public bool $trust_server_certificate = false;

    public bool $is_active = true;

    public function fillFrom(DbConnection $connection): void
    {
        $this->connectionId = $connection->id;
        $this->name = $connection->name;
        $this->driver = $connection->driver->value;
        $this->host = $connection->host;
        $this->port = $connection->port;
        $this->database = $connection->database;
        $this->username = (string) $connection->username;
        $this->password = '';
        $this->encrypt = $connection->encrypt;
        $this->trust_server_certificate = $connection->trust_server_certificate;
        $this->is_active = $connection->is_active;
    }

    public function toData(): DbConnectionData
    {
        $data = $this->validate();

        return new DbConnectionData(
            name: $data['name'],
            driver: DbDriver::from($data['driver']),
            host: $data['host'],
            port: $data['port'] === null ? null : (int) $data['port'],
            database: $data['database'],
            username: $data['username'] === '' ? null : $data['username'],
            password: $data['password'] === '' ? null : $data['password'],
            encrypt: (bool) $data['encrypt'],
            trustServerCertificate: (bool) $data['trust_server_certificate'],
            isActive: (bool) $data['is_active'],
        );
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        $sqlsrv = $this->driver === DbDriver::Sqlsrv->value;

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('db_connections', 'name')->ignore($this->connectionId)],
            'driver' => ['required', Rule::in(array_map(fn (DbDriver $driver): string => $driver->value, DbDriver::available()))],
            'host' => ['required', 'string', 'max:255'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:255'],
            'username' => [$sqlsrv ? 'required' : 'nullable', 'string', 'max:255'],
            'password' => [$sqlsrv && $this->connectionId === null ? 'required' : 'nullable', 'string', 'max:255'],
            'encrypt' => ['boolean'],
            'trust_server_certificate' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }
}
