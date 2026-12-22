<?php

declare(strict_types=1);

namespace App\Actions\Routines;

use App\Data\Schedules\ScheduleData;
use App\Mail\RoutineFailed;
use App\Models\RoutineRun;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Tells the project owner that a scheduled run failed, at most once a day (in Brasília) per routine: a routine
 * that keeps failing would fill their inbox otherwise.
 */
final readonly class NotifyRoutineFailure
{
    public function handle(RoutineRun $run): void
    {
        $project = $run->project()->firstOrFail();

        // Deleted during the run: the mail's link would open nothing.
        if ($project->trashed()) {
            return;
        }

        $key = "routine-failed:{$project->id}:{$run->name}:".now()->setTimezone(ScheduleData::TIMEZONE)->toDateString();

        if (Cache::add($key, true, now()->addDay())) {
            Mail::to($project->owner()->firstOrFail())->queue(new RoutineFailed($run));
        }
    }
}
