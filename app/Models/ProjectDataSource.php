<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProjectDataSourceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A free source the owner added to one project (ADR 0020).
 */
final class ProjectDataSource extends Model
{
    /** @use HasFactory<ProjectDataSourceFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return MorphTo<Dataset|NamedQuery, $this>
     */
    public function grantable(): MorphTo
    {
        return $this->morphTo();
    }
}
