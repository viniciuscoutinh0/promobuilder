<?php

declare(strict_types=1);

namespace App\Actions\Decks;

use App\Enums\DeckDeliveryStatus;
use App\Exceptions\Decks\DeliveryFailed;
use App\Jobs\DeliverDeckJob;
use App\Models\DeckDelivery;
use Illuminate\Database\Eloquent\Builder;

/**
 * Fails the deliveries whose job never came back (a lost queue entry, a killed worker).
 */
final readonly class FailLostDeckDeliveries
{
    /** Time a delivery may wait in the queue behind others before it counts as lost. */
    private const int QUEUE_WAIT_MINUTES = 15;

    /**
     * Deliveries a pending one may wait behind: one worker runs the on-screen exports first, and
     * schedules pile up on the same slot (Monday 08:00).
     */
    private const int QUEUED_RUNS_AHEAD = 12;

    public function __construct(private FailDeckDelivery $fail) {}

    /**
     * A delivery on its way is touched when each try starts and fails: longer than the wait for
     * the second try plus a whole run, and it was lost.
     */
    public static function afterMinutes(): int
    {
        return intdiv(DeliverDeckJob::RETRY_AFTER_SECONDS + DeliverDeckJob::timeoutSeconds(), 60) + self::QUEUE_WAIT_MINUTES;
    }

    /**
     * A pending delivery waits in the queue, or runs: lost after the runs that may come before it.
     */
    public static function queuedAfterMinutes(): int
    {
        return intdiv(DeliverDeckJob::timeoutSeconds() * self::QUEUED_RUNS_AHEAD, 60) + self::QUEUE_WAIT_MINUTES;
    }

    /**
     * @return int Deliveries failed.
     */
    public function handle(): int
    {
        $lost = DeckDelivery::query()
            ->where(fn (Builder $query) => $query
                ->where('status', DeckDeliveryStatus::Retrying)->where('updated_at', '<', now()->subMinutes(self::afterMinutes()))
                ->orWhere(fn (Builder $pending) => $pending
                    ->where('status', DeckDeliveryStatus::Pending)->where('updated_at', '<', now()->subMinutes(self::queuedAfterMinutes()))))
            ->with('schedule.project', 'schedule.owner')
            ->get();

        $lost->each(fn (DeckDelivery $delivery) => $this->fail->handle($delivery, DeliveryFailed::lost()));

        return $lost->count();
    }
}
