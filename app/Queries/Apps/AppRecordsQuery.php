<?php

declare(strict_types=1);

namespace App\Queries\Apps;

use App\Data\Apps\AppCollectionData;
use App\Data\Apps\AppRecordFilterData;
use App\Data\Apps\AppRecordPageData;
use App\Models\AppRecord;

/**
 * Lists records of an app collection. Field filters run in PHP: JSON path queries behave differently
 * on SQL Server and SQLite (.ai/rules/database.md), and collections are capped in size.
 */
final readonly class AppRecordsQuery
{
    private const int CHUNK = 500;

    public function handle(AppCollectionData $collection, AppRecordFilterData $filter): AppRecordPageData
    {
        $column = $filter->orderBy === 'updatedAt' ? 'updated_at' : 'created_at';
        $skip = ($filter->page - 1) * $filter->perPage;
        // One extra record tells whether another page exists.
        $wanted = $filter->perPage + 1;
        $matches = collect();

        $records = AppRecord::query()
            ->inCollection($collection)
            ->orderBy($column, $filter->direction)
            ->orderBy('id', $filter->direction)
            ->lazy(self::CHUNK);

        foreach ($records as $record) {
            if (! $this->matches($record->data, $filter->where)) {
                continue;
            }

            if ($skip > 0) {
                $skip--;

                continue;
            }

            $matches->push($record);

            if ($matches->count() === $wanted) {
                break;
            }
        }

        return new AppRecordPageData(
            records: $matches->take($filter->perPage)->values(),
            page: $filter->page,
            perPage: $filter->perPage,
            hasMore: $matches->count() > $filter->perPage,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string|int|float|bool|null>  $where
     */
    private function matches(array $data, array $where): bool
    {
        foreach ($where as $field => $expected) {
            $actual = $data[$field] ?? null;

            // 2 and 2.0 are the same JSON number; any other type mismatch is a miss.
            $equal = is_int($actual) || is_float($actual)
                ? (is_int($expected) || is_float($expected)) && $actual == $expected
                : $actual === $expected;

            if (! $equal) {
                return false;
            }
        }

        return true;
    }
}
