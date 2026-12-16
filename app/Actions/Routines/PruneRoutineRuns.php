<?php

declare(strict_types=1);

namespace App\Actions\Routines;

use App\Models\RoutineRun;

final readonly class PruneRoutineRuns
{
    /**
     * @return int Runs deleted.
     */
    public function handle(): int
    {
        return RoutineRun::query()->where('created_at', '<', now()->subDays(RoutineRun::KEEP_DAYS))->delete();
    }
}
