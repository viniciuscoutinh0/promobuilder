<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\AppRoutineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A routine of the published app that its owner turned on (ADR 0022). The routine itself lives in
 * the published version; this row only says it runs, and when next.
 */
final class AppRoutine extends Model
{
    /** @use HasFactory<AppRoutineFactory> */
    use HasFactory;

    /**
     * Also a deleted project: its history and the reports still name it.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    protected function casts(): array
    {
        return ['next_run_at' => 'datetime'];
    }
}
