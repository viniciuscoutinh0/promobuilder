<?php

declare(strict_types=1);

namespace App\Mail;

use App\Enums\ProjectSection;
use App\Mail\Concerns\EscapesMarkdown;
use App\Models\DeckDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells a schedule's owner that a delivery gave up, and how many got it first (ADR 0017).
 */
final class DeckDeliveryFailed extends Mailable implements ShouldQueue
{
    use EscapesMarkdown, Queueable, SerializesModels;

    public function __construct(public DeckDelivery $delivery) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "A entrega de \"{$this->delivery->schedule->project->name}\" não saiu");
    }

    public function content(): Content
    {
        $project = $this->delivery->schedule->project;
        $reason = (string) $this->delivery->failure;

        return new Content(markdown: 'mail.decks.failed', text: 'mail.decks.failed-text', with: [
            'url' => route('projects.show', ['project' => $project, 'tab' => 'mais', 'section' => ProjectSection::Schedules->value]),
            'projectName' => $project->name,
            'markdownProjectName' => self::plain($project->name),
            'reason' => $reason,
            'markdownReason' => self::plain($reason),
            'attempts' => $this->delivery->attempts,
            'sentCount' => $this->delivery->sentCount(),
        ]);
    }
}
