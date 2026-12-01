<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ColumnType;
use Database\Factories\DatasetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A table or view of a house database exposed to apps, limited to the columns the admin chose.
 */
final class Dataset extends Model
{
    /** @use HasFactory<DatasetFactory> */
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
     * @return array<string, ColumnType> Column name => type.
     */
    public function columnTypes(): array
    {
        $types = [];

        foreach ($this->columns as $column) {
            $types[$column['name']] = ColumnType::from($column['type']);
        }

        return $types;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'columns' => 'array',
            'is_active' => 'bool',
        ];
    }
}
