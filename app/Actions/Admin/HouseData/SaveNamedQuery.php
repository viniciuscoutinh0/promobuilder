<?php

declare(strict_types=1);

namespace App\Actions\Admin\HouseData;

use App\Data\HouseData\NamedQueryData;
use App\Exceptions\HouseData\HouseDataException;
use App\Exceptions\HouseData\InvalidNamedQuery;
use App\Models\NamedQuery;
use App\Services\HouseData\ReadOnlySql;
use Illuminate\Support\Facades\DB;

final readonly class SaveNamedQuery
{
    public function __construct(private ReadOnlySql $sql, private DescribeNamedQuery $describe, private ApproveProjectUses $approveProjectUses) {}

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
        $wasFree = $query->exists && ! $query->is_restricted;
        $query->fill([
            'db_connection_id' => $data->connectionId,
            'name' => $data->name,
            'label' => $data->label,
            'description' => $data->description,
            'sql' => $data->sql,
            'parameters' => $parameters,
            'columns' => null,
            'is_active' => $data->isActive,
            ...$data->access->flags(),
        ]);

        DB::transaction(function () use ($query, $wasFree): void {
            $query->save();

            if ($wasFree && $query->is_restricted) {
                $this->approveProjectUses->handle($query);
            }
        });

        try {
            $this->describe->handle($query);
        } catch (HouseDataException) {
            // Saved with unknown columns; promobuilder:describe-queries describes them later.
        }

        return $query;
    }
}
