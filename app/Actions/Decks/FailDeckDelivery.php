<?php

declare(strict_types=1);

namespace App\Actions\Decks;

use App\Enums\DeckDeliveryStatus;
use App\Exceptions\Decks\DeliveryFailed;
use App\Mail\DeckDeliveryFailed;
use App\Models\DeckDelivery;
use Illuminate\Support\Facades\Mail;

/**
 * Gives a delivery up: nothing more is sent, the history says why and the schedule's owner is told.
 */
final readonly class FailDeckDelivery
{
    public function handle(DeckDelivery $delivery, DeliveryFailed $reason): void
    {
        $delivery->update(['status' => DeckDeliveryStatus::Failed, 'failure' => $reason->getMessage()]);
        $owner = $delivery->schedule->owner;

        // Whoever deleted the deck meant the deliveries to stop, and the mail's link would open nothing.
        if ($owner !== null && ! $delivery->schedule->project->trashed()) {
            Mail::to($owner)->queue(new DeckDeliveryFailed($delivery));
        }
    }
}
