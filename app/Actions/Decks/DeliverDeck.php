<?php

declare(strict_types=1);

namespace App\Actions\Decks;

use App\Enums\DeckDeliveryStatus;
use App\Enums\DeckExportFormat;
use App\Exceptions\Decks\DeliveryFailed;
use App\Exceptions\Decks\DeliveryUnfinished;
use App\Exceptions\Exports\ExportFailed;
use App\Mail\DeckDelivered;
use App\Models\DeckDelivery;
use App\Models\User;
use App\Models\Version;
use App\Queries\Apps\AppAudienceQuery;
use App\Services\Exports\ExporterClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * One try of a deck delivery (ADR 0017): the published version, exported once per format with the
 * access of the schedule's owner, sent to every recipient who still opens the deck and did not get
 * it on an earlier try.
 */
final readonly class DeliverDeck
{
    public function __construct(
        private ExporterClient $exporter,
        private AppAudienceQuery $audience,
    ) {}

    /**
     * @param  CarbonImmutable|null  $mailUntil  After this, the try stops once it has sent to someone.
     *
     * @throws DeliveryFailed
     * @throws DeliveryUnfinished when time ran out with recipients left
     */
    public function handle(DeckDelivery $delivery, ?CarbonImmutable $mailUntil = null): void
    {
        $schedule = $delivery->schedule;
        $project = $schedule->project;
        $owner = $schedule->owner;
        $version = $project->publishedVersion()->first();

        if ($version === null) {
            throw DeliveryFailed::notPublished();
        }

        // The owner answers for what is sent. Who manages the schedules also opens the deck.
        if ($owner === null || ! $owner->can('manageDeckSchedules', $project)) {
            throw DeliveryFailed::ownerLostAccess($owner?->name);
        }

        $recipients = $this->audience->recipients($schedule);

        if ($recipients->isEmpty()) {
            throw DeliveryFailed::noRecipients();
        }

        $sent = $delivery->sent_to ?? [];
        $pending = $recipients->reject(fn (User $recipient): bool => in_array($recipient->id, $sent, true));

        if ($pending->isNotEmpty()) {
            $files = $this->export($version, $owner, $schedule->formats->all());
            $delivery->update(['version_id' => $version->id]);

            foreach ($pending->values() as $index => $recipient) {
                if ($index > 0 && $mailUntil !== null && now()->greaterThan($mailUntil)) {
                    throw new DeliveryUnfinished;
                }

                // One mail each: no recipient sees the others.
                $this->send($recipient, new DeckDelivered($schedule, $files, now()->toImmutable()));
                $sent[] = $recipient->id;
                $delivery->update(['sent_to' => $sent]);
            }
        }

        $delivery->update(['status' => DeckDeliveryStatus::Sent, 'delivered_at' => now(), 'failure' => null]);
    }

    /**
     * @param  list<DeckExportFormat>  $formats
     * @return list<array{format: DeckExportFormat, contents: string}>
     *
     * @throws DeliveryFailed
     */
    private function export(Version $version, User $owner, array $formats): array
    {
        try {
            return array_map(fn (DeckExportFormat $format): array => ['format' => $format, 'contents' => $this->exporter->export($version, $owner, $format)], $formats);
        } catch (ExportFailed $exception) {
            throw DeliveryFailed::exportFailed($exception);
        }
    }

    /**
     * @throws DeliveryFailed
     */
    private function send(User $recipient, DeckDelivered $mail): void
    {
        try {
            Mail::to($recipient)->send($mail);
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            throw DeliveryFailed::mailFailed($exception);
        }
    }
}
