<?php

declare(strict_types=1);

namespace App\Actions\Decks;

use App\Exceptions\Decks\DeliveryInFlight;
use App\Models\DeckSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Starts a delivery for every schedule whose time came, and moves it to its next run. A schedule
 * whose last delivery is still on its way skips this run.
 */
final readonly class RunDueDeckSchedules
{
    public function __construct(private StartDeckDelivery $start) {}

    /**
     * @return int Deliveries started.
     */
    public function handle(): int
    {
        $started = 0;

        foreach (DeckSchedule::query()->where('next_run_at', '<=', now())->whereHas('project', fn (Builder $project) => $project->withoutTrashed())->pluck('id') as $id) {
            $started += DB::transaction(function () use ($id): int {
                $schedule = DeckSchedule::query()->lockForUpdate()->find($id);

                // Another run took it, or it changed since.
                if ($schedule === null || $schedule->next_run_at->isFuture()) {
                    return 0;
                }

                $schedule->update(['next_run_at' => $schedule->nextRunAfter(now()->toImmutable())]);

                try {
                    $this->start->handle($schedule);
                } catch (DeliveryInFlight) {
                    return 0;
                }

                return 1;
            });
        }

        return $started;
    }
}
