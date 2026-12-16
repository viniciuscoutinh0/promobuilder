<?php

declare(strict_types=1);

namespace App\Queries\HouseData;

use App\Models\Dataset;
use App\Models\NamedQuery;

/**
 * The folders the admin filed datasets or named queries in, by name, with how many each holds.
 */
final readonly class SourceFoldersQuery
{
    /**
     * @param  class-string<Dataset|NamedQuery>  $model
     * @return list<array{name: string, total: int}>
     */
    public function handle(string $model): array
    {
        return $model::query()
            ->whereNotNull('folder')
            ->groupBy('folder')
            ->orderBy('folder')
            ->selectRaw('folder, count(*) as total')
            ->toBase()
            ->get()
            ->map(fn (object $row): array => ['name' => (string) $row->folder, 'total' => (int) $row->total])
            ->all();
    }
}
