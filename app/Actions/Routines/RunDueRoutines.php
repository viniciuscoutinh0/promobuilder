<?php

declare(strict_types=1);

namespace App\Actions\Routines;

use App\Jobs\RunRoutineJob;
use App\Models\AppRoutine;
use Illuminate\Support\Facades\DB;

/**
 * Queues every routine whose time came and moves it to its next run first, so two runs of the
 * scheduler never start it twice. One the published version no longer has waits instead.
 */
final readonly class RunDueRoutines
{
    /**
     * @return int Routines started.
     */
    public function handle(): int
    {
        $started = 0;

        foreach (AppRoutine::query()->where('next_run_at', '<=', now())->pluck('id') as $id) {
            $started += DB::transaction(function () use ($id): int {
                $enabled = AppRoutine::query()->lockForUpdate()->find($id);

                // Another run took it, or it changed since.
                if ($enabled === null || $enabled->next_run_at === null || $enabled->next_run_at->isFuture()) {
                    return 0;
                }

                $routine = $enabled->project()->firstOrFail()->publishedVersion()->first()?->routine($enabled->name);
                $enabled->update(['next_run_at' => $routine?->schedule->nextRunAfter(now()->toImmutable())]);

                if ($routine === null) {
                    return 0;
                }

                RunRoutineJob::dispatch($enabled->project_id, $enabled->name)->afterCommit();

                return 1;
            });
        }

        return $started;
    }
}
