<?php

declare(strict_types=1);

namespace App\Queries\HouseData;

use App\Enums\GrantableKind;
use App\Models\SourceFolder;

/**
 * The admin's folders of datasets or of named queries, empty ones too, by name, with how many each holds.
 */
final readonly class SourceFoldersQuery
{
    /**
     * @return list<array{name: string, total: int}>
     */
    public function handle(GrantableKind $kind): array
    {
        $totals = $kind->modelClass()::query()
            ->whereNotNull('folder')
            ->groupBy('folder')
            ->selectRaw('folder, count(*) as total')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->folder => (int) $row->total]);

        return SourceFolder::query()
            ->where('kind', $kind)
            ->orderBy('name')
            ->pluck('name')
            ->map(fn (string $name): array => ['name' => $name, 'total' => $totals->get($name, 0)])
            ->all();
    }
}
