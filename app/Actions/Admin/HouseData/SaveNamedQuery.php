<?php

declare(strict_types=1);

namespace App\Actions\Admin\HouseData;

use App\Data\HouseData\NamedQueryData;
use App\Exceptions\HouseData\HouseDataException;
use App\Exceptions\HouseData\InvalidNamedQuery;
use App\Models\DbConnection;
use App\Models\NamedQuery;
use App\Services\HouseData\HouseDatabase;
use App\Services\HouseData\ReadOnlySql;

final readonly class SaveNamedQuery
{
    public function __construct(private ReadOnlySql $sql, private HouseDatabase $database) {}

    public function handle(?NamedQuery $query, NamedQueryData $data): NamedQuery
    {
        $this->sql->assertRead($data->sql);

        $placeholders = $this->sql->placeholders($data->sql);
        $declared = array_column($data->parameters, 'name');
        $missing = array_values(array_diff($placeholders, $declared));
        $unused = array_values(array_diff($declared, $placeholders));

        if ($missing !== [] || $unused !== []) {
            throw InvalidNamedQuery::parameterMismatch($missing, $unused);
        }

        $parameters = array_map(fn (array $parameter): array => [
            'name' => $parameter['name'],
            'type' => $parameter['type'],
            'required' => (bool) $parameter['required'],
        ], $data->parameters);

        $query ??= new NamedQuery;
        $query->fill([
            'db_connection_id' => $data->connectionId,
            'name' => $data->name,
            'label' => $data->label,
            'description' => $data->description,
            'sql' => $data->sql,
            'parameters' => $parameters,
            'columns' => $this->describe($data, $parameters),
            'is_active' => $data->isActive,
        ])->save();

        return $query;
    }

    /**
     * The columns the agent types the rows with. Null when the database cannot describe the
     * query now (offline, busy): the agent then reads the columns from the first rows.
     *
     * @param  list<array{name: string, type: string, required: bool}>  $parameters
     * @return list<array{name: string, type: string}>|null
     */
    private function describe(NamedQueryData $data, array $parameters): ?array
    {
        $connection = DbConnection::query()->find($data->connectionId);

        try {
            return $connection === null ? null : $this->database->describeQuery($connection, $data->sql, $parameters);
        } catch (HouseDataException) {
            return null;
        }
    }
}
