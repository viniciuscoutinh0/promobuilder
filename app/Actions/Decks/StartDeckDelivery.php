<?php

declare(strict_types=1);

namespace App\Actions\Decks;

use App\Enums\DeckDeliveryStatus;
use App\Exceptions\Decks\DeliveryInFlight;
use App\Jobs\DeliverDeckJob;
use App\Models\DeckDelivery;
use App\Models\DeckSchedule;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Starts a delivery of a schedule, at its time or by hand (requested_by), with fresh data. A
 * schedule sends one delivery at a time: the lock on its row keeps two starts from both passing.
 */
final readonly class StartDeckDelivery
{
    /**
     * @throws DeliveryInFlight
     */
    public function handle(DeckSchedule $schedule, ?User $requester = null): DeckDelivery
    {
        return DB::transaction(function () use ($schedule, $requester): DeckDelivery {
            DeckSchedule::query()->lockForUpdate()->findOrFail($schedule->id);

            if ($schedule->deliveries()->inFlight()->exists()) {
                throw new DeliveryInFlight;
            }

            $delivery = $schedule->deliveries()->create(['status' => DeckDeliveryStatus::Pending, 'requested_by' => $requester?->id]);
            DeliverDeckJob::dispatch($delivery->id)->afterCommit();

            return $delivery;
        });
    }
}
