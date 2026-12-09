<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Decks\DeliverDeck;
use App\Enums\DeckDeliveryStatus;
use App\Exceptions\Decks\DeliveryFailed;
use App\Exceptions\Exports\ExportFailed;
use App\Mail\DeckDeliveryFailed;
use App\Models\DeckDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Runs one deck delivery. A failure tries again once after RETRY_MINUTES; a second failure sends
 * nothing and tells the schedule's owner why (ADR 0017).
 */
final class DeliverDeckJob implements ShouldQueue
{
    use Queueable;

    public const int RETRY_MINUTES = 10;

    public const int MAX_ATTEMPTS = 2;

    public int $tries = 1;

    // One export per format (ExporterClient waits up to 110 s each) plus the mails. Overrides the
    // exports worker's --timeout; under the redis retry_after.
    public int $timeout = 300;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $deliveryId)
    {
        $this->onQueue(ExportDeckJob::QUEUE);
    }

    public function handle(DeliverDeck $deliver): void
    {
        $delivery = DeckDelivery::query()->find($this->deliveryId);

        if ($delivery === null || in_array($delivery->status, [DeckDeliveryStatus::Sent, DeckDeliveryStatus::Failed], true)) {
            return;
        }

        $delivery->increment('attempts');

        try {
            $deliver->handle($delivery);
        } catch (DeliveryFailed|ExportFailed $exception) {
            $this->fail($delivery, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            $this->fail($delivery, ExportFailed::unexpected()->getMessage());
        }
    }

    public function failed(?Throwable $exception): void
    {
        $delivery = DeckDelivery::query()->find($this->deliveryId);

        if ($delivery !== null && ! in_array($delivery->status, [DeckDeliveryStatus::Sent, DeckDeliveryStatus::Failed], true)) {
            $this->fail($delivery, ExportFailed::tookTooLong()->getMessage());
        }
    }

    private function fail(DeckDelivery $delivery, string $reason): void
    {
        if ($delivery->attempts < self::MAX_ATTEMPTS) {
            $delivery->update(['status' => DeckDeliveryStatus::Retrying, 'failure' => $reason]);
            self::dispatch($delivery->id)->delay(now()->addMinutes(self::RETRY_MINUTES));

            return;
        }

        $delivery->update(['status' => DeckDeliveryStatus::Failed, 'failure' => $reason]);
        $owner = $delivery->schedule->owner;

        if ($owner !== null) {
            Mail::to($owner)->queue(new DeckDeliveryFailed($delivery));
        }
    }
}
