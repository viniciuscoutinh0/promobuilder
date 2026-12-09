<?php

declare(strict_types=1);

namespace App\Mail;

use App\Enums\DeckExportFormat;
use App\Mail\Concerns\EscapesMarkdown;
use App\Models\DeckSchedule;
use App\Services\Decks\DeckScheduleClock;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A scheduled delivery of a deck (ADR 0017): the exported files and the link to the live deck.
 * Sent from the delivery job, not queued again: the job knows whether it went out.
 */
final class DeckDelivered extends Mailable
{
    use EscapesMarkdown;

    /**
     * @param  array<string, string>  $files  format => contents
     */
    public function __construct(public DeckSchedule $schedule, public array $files, public CarbonImmutable $sentAt) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->schedule->project->name} · {$this->date()}");
    }

    public function content(): Content
    {
        $project = $this->schedule->project;

        return new Content(markdown: 'mail.decks.delivered', text: 'mail.decks.delivered-text', with: [
            'url' => route('apps.open', ['project' => $project->slug]),
            'projectName' => $project->name,
            'markdownProjectName' => self::plain($project->name),
            'ownerName' => (string) $this->schedule->owner?->name,
            'markdownOwnerName' => self::plain((string) $this->schedule->owner?->name),
            'date' => $this->date(),
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $name = trim((string) preg_replace('/[\x00-\x1f\x7f\s]+/', ' ', str_replace(['/', '\\', '"'], ' ', $this->schedule->project->name))) ?: 'apresentacao';

        return array_values(array_map(
            fn (string $format, string $contents): Attachment => Attachment::fromData(fn (): string => $contents, "{$name}.{$format}")
                ->withMime(DeckExportFormat::from($format)->mimeType()),
            array_keys($this->files),
            $this->files,
        ));
    }

    private function date(): string
    {
        return $this->sentAt->setTimezone(DeckScheduleClock::TIMEZONE)->format('d/m/Y');
    }
}
