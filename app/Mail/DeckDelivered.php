<?php

declare(strict_types=1);

namespace App\Mail;

use App\Enums\DeckExportFormat;
use App\Mail\Concerns\EscapesMarkdown;
use App\Models\DeckSchedule;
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
     * @param  list<array{format: DeckExportFormat, contents: string}>  $files
     */
    public function __construct(public DeckSchedule $schedule, public array $files, public CarbonImmutable $sentAt) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->schedule->project->name} · {$this->date()}");
    }

    public function content(): Content
    {
        $project = $this->schedule->project;
        $ownerName = (string) $this->schedule->owner?->name;

        return new Content(markdown: 'mail.decks.delivered', text: 'mail.decks.delivered-text', with: [
            'url' => route('apps.open', ['project' => $project->slug]),
            'projectName' => $project->name,
            'markdownProjectName' => self::plain($project->name),
            'ownerName' => $ownerName,
            'markdownOwnerName' => self::plain($ownerName),
            'date' => $this->date(),
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return array_map(
            fn (array $file): Attachment => Attachment::fromData(fn (): string => $file['contents'], $this->schedule->project->deckFileName($file['format']))
                ->withMime($file['format']->mimeType()),
            $this->files,
        );
    }

    private function date(): string
    {
        return $this->sentAt->setTimezone(DeckSchedule::TIMEZONE)->format('d/m/Y');
    }
}
