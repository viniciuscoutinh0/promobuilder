<?php

declare(strict_types=1);

namespace App\Models;

use App\Data\Apps\AppCollectionData;
use App\Enums\AppEnvironment;
use App\Enums\CollectionAccess;
use Database\Factories\AppRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A document stored by a generated app through the SDK (db.collection(...)).
 */
final class AppRecord extends Model
{
    /** @use HasFactory<AppRecordFactory> */
    use HasFactory;

    use HasUlids;

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Records the user may reach in the collection: per-user collections only show their own.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inCollection(Builder $query, AppCollectionData $collection): void
    {
        $query->where('project_id', $collection->projectId)
            ->where('environment', $collection->environment->value)
            ->where('collection', $collection->name)
            ->when(
                $collection->access === CollectionAccess::PerUser,
                fn (Builder $query) => $query->where('owner_id', $collection->userId),
            );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'environment' => AppEnvironment::class,
            'owner_id' => 'int',
            'data' => 'array',
        ];
    }
}
