<?php

declare(strict_types=1);

namespace App\Actions\Decks;

use App\Enums\DeckDeliveryStatus;
use App\Exceptions\Decks\DeliveryFailed;
use App\Exceptions\Exports\ExportFailed;
use App\Mail\DeckDelivered;
use App\Models\DeckDelivery;
use App\Queries\Decks\DeckAudienceQuery;
use App\Services\Exports\ExporterClient;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * One delivery of a deck schedule (ADR 0017): the published version, exported once per format
 * with the access of the schedule's owner, sent to every recipient who still opens the deck.
 */
final readonly class DeliverDeck
{
    public function __construct(
        private ExporterClient $exporter,
        private DeckAudienceQuery $audience,
    ) {}

    /**
     * @throws DeliveryFailed
     * @throws ExportFailed
     */
    public function handle(DeckDelivery $delivery): void
    {
        $schedule = $delivery->schedule;
        $project = $schedule->project;
        $owner = $schedule->owner;
        $version = $project->publishedVersion()->first();

        if ($version === null) {
            throw DeliveryFailed::notPublished();
        }

        if (! $owner->can('openApp', $project)) {
            throw DeliveryFailed::ownerLostAccess($owner->name);
        }

        $recipients = $this->audience->recipients($schedule);

        if ($recipients->isEmpty()) {
            throw DeliveryFailed::noRecipients();
        }

        $files = [];
        foreach ($schedule->exportFormats() as $format) {
            $files[$format->value] = $this->exporter->export($version, $owner, $format);
        }

        $delivery->update(['version_id' => $version->id]);

        try {
            foreach ($recipients as $recipient) {
                // One mail each: no recipient sees the others.
                Mail::to($recipient)->send(new DeckDelivered($schedule, $files, now()->toImmutable()));
            }
        } catch (Throwable $exception) {
            report($exception);

            throw DeliveryFailed::mailFailed();
        }

        $delivery->update([
            'status' => DeckDeliveryStatus::Sent,
            'recipients' => $recipients->count(),
            'delivered_at' => now(),
            'failure' => null,
        ]);
    }
}
