<?php

declare(strict_types=1);

namespace App\Services\Routines;

use App\Data\AppData\AppRowFilterData;
use App\Data\Apps\AppContextData;
use App\Data\HouseData\DatasetFilterData;
use App\Data\Routines\RoutineData;
use App\Enums\ColumnType;
use App\Enums\GrantableKind;
use App\Enums\RoutineSource;
use App\Exceptions\Apps\AppDataNotGranted;
use App\Exceptions\Routines\RoutineFailed;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Queries\HouseData\GrantedSourceQuery;
use App\Rules\WhereFilter;
use App\Services\AppData\AppTableStore;
use App\Services\HouseData\HouseDatabase;

/**
 * Reads the rows of a routine with the access of the context's person, through the same store and
 * grants as the gateway (ADR 0022). At most MAX_ROWS rows.
 */
final readonly class RoutineReader
{
    public const int MAX_ROWS = 500;

    public function __construct(
        private AppTableStore $store,
        private HouseDatabase $house,
        private GrantedSourceQuery $granted,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function read(AppContextData $context, RoutineData $routine): array
    {
        $name = $routine->sourceName();
        /** @var array<string, mixed> $where */
        $where = $routine->read['where'] ?? [];
        /** @var array<string, mixed> $params */
        $params = $routine->read['params'] ?? [];

        $rows = match ($routine->source()) {
            RoutineSource::Table => $this->table($context, $name, $where),
            RoutineSource::Query => $this->store->query($context, $context->manifest->query($name) ?? throw RoutineFailed::because("Query \"{$name}\" is not in the served version."),
                array_intersect_key($params, array_flip($context->manifest->query($name)->params))),
            RoutineSource::Dataset => $this->dataset($context, $name, $where),
            RoutineSource::CompanyQuery => $this->companyQuery($context, $name, $params),
        };

        return array_slice(array_values($rows), 0, self::MAX_ROWS);
    }

    /**
     * @param  array<string, mixed>  $where
     * @return list<array<string, mixed>>
     */
    private function table(AppContextData $context, string $name, array $where): array
    {
        $table = $this->store->appTable($context, $name);
        $this->checkWhere(WhereFilter::forAppTable($table->schema->columnNames()), $name, $where);

        return $this->store->list($table, new AppRowFilterData($where, perPage: self::MAX_ROWS))->rows;
    }

    /**
     * @param  array<string, mixed>  $where
     * @return list<array<string, mixed>>
     */
    private function dataset(AppContextData $context, string $name, array $where): array
    {
        $dataset = $this->granted->handle($context->project, GrantableKind::Dataset, $name);
        if (! $dataset instanceof Dataset) {
            throw AppDataNotGranted::for(GrantableKind::Dataset, $name);
        }

        $this->checkWhere(WhereFilter::forDataset(array_column($dataset->columns ?? [], 'name')), $name, $where);

        return $this->house->selectDataset($dataset, new DatasetFilterData($where, perPage: self::MAX_ROWS))->rows;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return list<array<string, mixed>>
     */
    private function companyQuery(AppContextData $context, string $name, array $params): array
    {
        $query = $this->granted->handle($context->project, GrantableKind::NamedQuery, $name);
        if (! $query instanceof NamedQuery) {
            throw AppDataNotGranted::for(GrantableKind::NamedQuery, $name);
        }

        $values = [];
        foreach ($query->parameters ?? [] as $parameter) {
            $value = $params[$parameter['name']] ?? null;
            if ($value === null && $parameter['required']) {
                throw RoutineFailed::because("Query \"{$name}\" needs the parameter \"{$parameter['name']}\" in read.params.");
            }
            $values[$parameter['name']] = ColumnType::from($parameter['type'])->fromInput($value);
        }

        return $this->house->runQuery($query, $values);
    }

    /**
     * @param  array<string, mixed>  $where
     */
    private function checkWhere(WhereFilter $filter, string $name, array $where): void
    {
        $problem = $where === [] ? null : $filter->problem($where);

        if ($problem !== null) {
            throw RoutineFailed::because("read.where of \"{$name}\": {$problem}");
        }
    }
}
