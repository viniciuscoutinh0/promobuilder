<?php

declare(strict_types=1);

namespace App\Actions\Decks;

use App\Enums\DeckDeliveryStatus;
use App\Jobs\DeliverDeckJob;
use App\Models\DeckSchedule;
use App\Services\Decks\DeckScheduleClock;
use Illuminate\Support\Facades\DB;

/**
 * Starts a delivery for every schedule whose time came, and moves it to its next run.
 */
final readonly class RunDueDeckSchedules
{
    public function __construct(private DeckScheduleClock $clock) {}

    /**
     * @return int Deliveries started.
     */
    public function handle(): int
    {
        $started = 0;

        foreach (DeckSchedule::query()->where('next_run_at', '<=', now())->pluck('id') as $id) {
            $delivery = DB::transaction(function () use ($id) {
                $schedule = DeckSchedule::query()->lockForUpdate()->find($id);

                // Another run took it, or it changed since.
                if ($schedule === null || $schedule->next_run_at->isFuture()) {
                    return null;
                }

                $schedule->update(['next_run_at' => $this->clock->next($schedule->frequency, $schedule->time, $schedule->weekday, $schedule->month_day, now()->toImmutable())]);

                return $schedule->deliveries()->create(['status' => DeckDeliveryStatus::Pending]);
            });

            if ($delivery !== null) {
                DeliverDeckJob::dispatch($delivery->id);
                $started++;
            }
        }

        return $started;
    }
}
