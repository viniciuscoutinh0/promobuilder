<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\NamedQueryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * SQL written by an admin (reports, aggregations); apps call it by name with typed parameters.
 */
final class NamedQuery extends Model
{
    /** @use HasFactory<NamedQueryFactory> */
    use HasFactory;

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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parameters' => 'array',
            'columns' => 'array',
            'is_active' => 'bool',
        ];
    }
}
