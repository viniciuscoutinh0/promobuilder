<?php

declare(strict_types=1);

namespace App\Queries\HouseData;

use App\Data\HouseData\SourceFilterData;
use App\Models\Dataset;
use App\Models\NamedQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * The admin's list of datasets or named queries, narrowed by search, folder and filters.
 */
final readonly class AdminSourcesQuery
{
    /**
     * @template T of Dataset|NamedQuery
     *
     * @param  class-string<T>  $model
     * @return Collection<int, T>
     */
    public function handle(string $model, SourceFilterData $filters): Collection
    {
        $search = Str::lower(trim($filters->search));
        $term = '%'.addcslashes($search, '\\%_').'%';

        return $model::query()
            ->with('connection:id,name')
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $inner) use ($term): void {
                foreach (['label', 'name', 'description', 'folder'] as $column) {
                    $inner->orWhereRaw("lower({$column}) like ? escape '\\'", [$term]);
                }
            }))
            ->when($filters->folder === '', fn (Builder $query) => $query->whereNull('folder'))
            ->when(($filters->folder ?? '') !== '', fn (Builder $query) => $query->where('folder', $filters->folder))
            ->when($filters->connectionId !== null, fn (Builder $query) => $query->where('db_connection_id', $filters->connectionId))
            ->when($filters->status !== null, fn (Builder $query) => $query->where('is_active', $filters->status?->isActive()))
            ->when($filters->access !== null, fn (Builder $query) => $query->where($filters->access?->flags() ?? []))
            ->orderBy('label')
            ->orderBy('id')
            ->get();
    }
}
