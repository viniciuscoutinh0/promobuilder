<?php

declare(strict_types=1);

namespace App\Actions\Decks;

use App\Exceptions\Decks\DeliveryFailed;
use App\Jobs\DeliverDeckJob;
use App\Models\DeckDelivery;

/**
 * Fails the deliveries whose job never came back (a lost queue entry, a killed worker).
 */
final readonly class FailLostDeckDeliveries
{
    /** Time a delivery may wait in the queue behind others before it counts as lost. */
    private const int QUEUE_WAIT_MINUTES = 15;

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
     * @return int Deliveries failed.
     */
    public function handle(): int
    {
        $lost = DeckDelivery::query()
            ->inFlight()
            ->where('updated_at', '<', now()->subMinutes(self::afterMinutes()))
            ->with('schedule.project', 'schedule.owner')
            ->get();

        $lost->each(fn (DeckDelivery $delivery) => $this->fail->handle($delivery, DeliveryFailed::lost()));

        return $lost->count();
    }
}
