<?php

declare(strict_types=1);

namespace App\Actions\Decks;

use App\Enums\DeckDeliveryStatus;
use App\Exceptions\Decks\DeliveryFailed;
use App\Jobs\DeliverDeckJob;
use App\Models\DeckDelivery;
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
    /** A delivery waiting longer than this was lost (job never ran): the history says so. */
    public const int LOST_AFTER_MINUTES = 30;

    public function handle(): int
    {
        $started = 0;

        DeckDelivery::query()
            ->whereIn('status', [DeckDeliveryStatus::Pending, DeckDeliveryStatus::Retrying])
            ->where('updated_at', '<', now()->subMinutes(self::LOST_AFTER_MINUTES))
            ->update(['status' => DeckDeliveryStatus::Failed, 'failure' => DeliveryFailed::lost()->getMessage(), 'updated_at' => now()]);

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
