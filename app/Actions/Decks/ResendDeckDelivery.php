<?php

declare(strict_types=1);

namespace App\Actions\Decks;

use App\Enums\DeckDeliveryStatus;
use App\Jobs\DeliverDeckJob;
use App\Models\DeckDelivery;
use App\Models\DeckSchedule;
use App\Models\User;

/**
 * Sends a schedule's deck now, as a new delivery with fresh data.
 */
final readonly class ResendDeckDelivery
{
    public function handle(DeckSchedule $schedule, User $user): DeckDelivery
    {
        $delivery = $schedule->deliveries()->create(['status' => DeckDeliveryStatus::Pending, 'requested_by' => $user->id]);
        DeliverDeckJob::dispatch($delivery->id);

        return $delivery;
    }
}
