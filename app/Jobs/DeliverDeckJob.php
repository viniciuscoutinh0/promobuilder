<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Decks\DeliverDeck;
use App\Actions\Decks\FailDeckDelivery;
use App\Enums\DeckDeliveryStatus;
use App\Enums\DeckExportFormat;
use App\Exceptions\Decks\DeliveryFailed;
use App\Exceptions\Decks\DeliveryUnfinished;
use App\Models\DeckDelivery;
use App\Services\Exports\ExporterClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\TimeoutExceededException;
use Throwable;

/**
 * Runs a deck delivery. A retryable failure tries once more ten minutes later; the second failure,
 * or one that would fail the same way again, sends nothing more and tells the owner (ADR 0017).
 */
final class DeliverDeckJob implements ShouldQueue
{
    use Queueable;

    /** Processed by the exports worker after the downloads people wait for on screen. */
    public const string QUEUE = 'deliveries';

    public const int RETRY_AFTER_SECONDS = 600;

    private const int MAILING_SECONDS = 80;

    /** Left for recording the last mail before the worker's time limit. */
    private const int MARGIN_SECONDS = 20;

    public int $tries = 2;

    public int $timeout;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $deliveryId)
    {
        $this->timeout = self::timeoutSeconds();
        $this->onQueue(self::QUEUE);
    }

    /**
     * One export per format, each bounded by the exporter client, then the mails.
     */
    public static function timeoutSeconds(): int
    {
        return count(DeckExportFormat::cases()) * ExporterClient::TIMEOUT_SECONDS + self::MAILING_SECONDS;
    }

    public function handle(DeliverDeck $deliver, FailDeckDelivery $fail): void
    {
        $delivery = DeckDelivery::query()->find($this->deliveryId);

        if ($delivery === null || $delivery->status->isFinal()) {
            return;
        }

        $delivery->update(['attempts' => $this->attempts()]);
        $mailUntil = now()->addSeconds($this->timeout - self::MARGIN_SECONDS)->toImmutable();

        try {
            $deliver->handle($delivery, $mailUntil);
        } catch (DeliveryUnfinished) {
            // Progress was made: the rest goes in a fresh job with its own time and tries.
            self::dispatch($delivery->id);
        } catch (DeliveryFailed $exception) {
            $this->tryFailed($delivery, $exception, $fail);
        } catch (Throwable $exception) {
            report($exception);
            $this->tryFailed($delivery, DeliveryFailed::unexpected(), $fail);
        }
    }

    /**
     * Only the time limit or a crashed worker gets here: handle() catches every failure.
     */
    public function failed(?Throwable $exception): void
    {
        $delivery = DeckDelivery::query()->find($this->deliveryId);

        if ($delivery !== null && ! $delivery->status->isFinal()) {
            app(FailDeckDelivery::class)->handle($delivery, $exception instanceof TimeoutExceededException ? DeliveryFailed::timedOut() : DeliveryFailed::unexpected());
        }
    }

    private function tryFailed(DeckDelivery $delivery, DeliveryFailed $exception, FailDeckDelivery $fail): void
    {
        if (! $exception->retryable || $this->attempts() >= $this->tries) {
            $fail->handle($delivery, $exception);

            return;
        }

        $delivery->update(['status' => DeckDeliveryStatus::Retrying, 'failure' => $exception->getMessage()]);
        $this->release(self::RETRY_AFTER_SECONDS);
    }
}
