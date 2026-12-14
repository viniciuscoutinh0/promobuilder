<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Enums\ColumnType;
use App\Enums\GrantStatus;
use App\Enums\SourceAccess;
use App\Models\DataGrant;
use App\Models\DbConnection;
use App\Models\Project;
use App\Models\ProjectDataSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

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
     * @return MorphMany<DataGrant, $this>
     */
    public function grants(): MorphMany
    {
        return $this->morphMany(DataGrant::class, 'grantable');
    }

    /**
     * @return MorphMany<ProjectDataSource, $this>
     */
    public function projectUses(): MorphMany
    {
        return $this->morphMany(ProjectDataSource::class, 'grantable');
    }

    public function access(): SourceAccess
    {
        return SourceAccess::fromFlags($this->is_restricted, $this->is_global);
    }

    /**
     * @param  Builder<$this>  $query
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('is_active', true)->whereHas('connection', fn (Builder $connection) => $connection->where('is_active', true));
    }

    /**
     * What a project can read (ADR 0020): an open source, a restricted one approved for the project's
     * owner, or a free one the project added.
     *
     * @param  Builder<$this>  $query
     */
    public function scopeUsableBy(Builder $query, Project $project): void
    {
        $query->available()->where(fn (Builder $access) => $access
            ->where(fn (Builder $open) => $open->where('is_restricted', false)->where('is_global', true))
            ->orWhere(fn (Builder $approved) => $approved->where('is_restricted', true)->whereHas('grants', fn (Builder $grant) => $grant
                ->where('user_id', $project->owner_id)
                ->where('status', GrantStatus::Approved->value)))
            ->orWhere(fn (Builder $added) => $added->where('is_restricted', false)->where('is_global', false)->whereHas('projectUses', fn (Builder $use) => $use
                ->where('project_id', $project->id))));
    }

    public function isAvailable(): bool
    {
        return $this->is_active && $this->connection()->where('is_active', true)->exists();
    }

    /**
     * @return array<string, ColumnType>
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
