<?php

declare(strict_types=1);

namespace App\Queries\HouseData;

use App\Enums\GrantStatus;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;

/**
 * The dataset or named query an app may use right now: approved for the project, active, on an
 * active connection. Null otherwise.
 */
final readonly class GrantedSourceQuery
{
    /**
     * @template T of Dataset|NamedQuery
     *
     * @param  class-string<T>  $type
     * @return T|null
     */
    public function handle(Project $project, string $type, string $name): Dataset|NamedQuery|null
    {
        return $type::query()
            ->with('connection')
            ->where('name', $name)
            ->where('is_active', true)
            ->whereHas('connection', fn (Builder $query) => $query->where('is_active', true))
            ->whereHas('grants', fn (Builder $query) => $query
                ->where('project_id', $project->id)
                ->where('status', GrantStatus::Approved->value))
            ->first();
    }
}
