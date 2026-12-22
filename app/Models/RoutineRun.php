<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppEnvironment;
use App\Enums\RoutineRunStatus;
use App\Enums\RoutineTrigger;
use Database\Factories\RoutineRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One run of an app routine (ADR 0022).
 */
final class RoutineRun extends Model
{
    /** @use HasFactory<RoutineRunFactory> */
    use HasFactory;

    /** The screen shows the last 20; older runs go after this many days (PruneRoutineRuns). */
    public const int KEEP_DAYS = 90;

    /**
     * Also a deleted project: its history and the reports still name it.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'environment' => AppEnvironment::class,
            'trigger' => RoutineTrigger::class,
            'status' => RoutineRunStatus::class,
            'rows' => 'integer',
        ];
    }
}
