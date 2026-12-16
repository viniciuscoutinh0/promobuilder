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
use Illuminate\Support\Facades\Validator;

/**
 * Reads the rows of a routine with the access of the context's person, through the same store and
 * grants as the gateway (ADR 0022). At most MAX_ROWS rows.
 */
final readonly class RoutineReader
{
    public const int MAX_ROWS = 500;

    /** MAX_ROWS, lowered by tests only. */
    public static int $maxRows = self::MAX_ROWS;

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
            RoutineSource::Query => $this->appQuery($context, $name, $params),
            RoutineSource::Dataset => $this->dataset($context, $name, $where),
            RoutineSource::CompanyQuery => $this->companyQuery($context, $name, $params),
        };

        return $this->notCut($name, array_values($rows), count($rows) > self::$maxRows);
    }

    /**
     * Cut rows would make a wrong count, a short CSV and half-done writes: fail instead.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function notCut(string $name, array $rows, bool $more): array
    {
        if ($more) {
            throw RoutineFailed::because('The read found more than '.self::$maxRows." rows; narrow read.where or the query of \"{$name}\".");
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $where
     * @return list<array<string, mixed>>
     */
    private function table(AppContextData $context, string $name, array $where): array
    {
        $table = $this->store->appTable($context, $name);
        $this->checkWhere(WhereFilter::forAppTable($table->schema->columnNames()), $name, $where);

        $page = $this->store->list($table, new AppRowFilterData($where, perPage: self::$maxRows));

        return $this->notCut($name, $page->rows, $page->hasMore);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return list<array<string, mixed>>
     */
    private function appQuery(AppContextData $context, string $name, array $params): array
    {
        $query = $context->manifest->query($name) ?? throw RoutineFailed::because("Query \"{$name}\" is not in the served version.");

        return $this->store->query($context, $query, array_intersect_key($params, array_flip($query->params)));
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

        $page = $this->house->selectDataset($dataset, new DatasetFilterData($where, perPage: self::$maxRows));

        return $this->notCut($name, $page->rows, $page->hasMore);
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
            $type = ColumnType::from($parameter['type']);
            if ($value === null && $parameter['required']) {
                throw RoutineFailed::because("Query \"{$name}\" needs the parameter \"{$parameter['name']}\" in read.params.");
            }
            // As the gateway checks it (RunNamedQueryRequest): a cast would turn "doze" into 0.
            if ($value !== null && Validator::make(['value' => $value], ['value' => $type->validationRules()])->fails()) {
                throw RoutineFailed::because("Query \"{$name}\": read.params \"{$parameter['name']}\" must be {$parameter['type']}.");
            }
            $values[$parameter['name']] = $type->fromInput($value);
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
