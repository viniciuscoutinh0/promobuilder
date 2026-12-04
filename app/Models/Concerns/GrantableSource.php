<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Enums\ColumnType;
use App\Enums\GrantableKind;
use App\Enums\GrantStatus;
use App\Models\DbConnection;
use App\Models\Project;
use App\Models\ProjectDataGrant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * House data a project can be granted (a dataset or a named query): read from a connection,
 * switched on and off by admins, used by a project only after an admin approves it.
 */
trait GrantableSource
{
    /**
     * @return BelongsTo<DbConnection, $this>
     */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(DbConnection::class, 'db_connection_id');
    }

    /**
     * @return MorphMany<ProjectDataGrant, $this>
     */
    public function grants(): MorphMany
    {
        return $this->morphMany(ProjectDataGrant::class, 'grantable');
    }

    /**
     * Active, on an active connection: a source anyone may ask for.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('is_active', true)->whereHas('connection', fn (Builder $connection) => $connection->where('is_active', true));
    }

    /**
     * Available and approved for $project: a source its app may use now.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeUsableBy(Builder $query, Project $project): void
    {
        $query->available()->whereHas('grants', fn (Builder $grant) => $grant
            ->where('project_id', $project->id)
            ->where('status', GrantStatus::Approved->value));
    }

    public function grantableKind(): GrantableKind
    {
        return GrantableKind::from($this->getMorphClass());
    }

    public function isAvailable(): bool
    {
        return $this->is_active && $this->connection()->where('is_active', true)->exists();
    }

    /**
     * Typed columns: a dataset's exposed ones, or what a named query was described to return.
     *
     * @return array<string, ColumnType> Column name => type.
     */
    public function columnTypes(): array
    {
        $types = [];

        foreach ($this->columns ?? [] as $column) {
            $types[$column['name']] = ColumnType::from($column['type']);
        }

        return $types;
    }
}
