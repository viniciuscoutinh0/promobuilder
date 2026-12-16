<?php

declare(strict_types=1);

namespace App\Mail;

use App\Enums\ProjectSection;
use App\Mail\Concerns\EscapesMarkdown;
use App\Models\RoutineRun;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the project owner that a scheduled routine failed, and why (ADR 0022).
 */
final class RoutineFailed extends Mailable implements ShouldQueue
{
    use EscapesMarkdown, Queueable, SerializesModels;

    public function __construct(public RoutineRun $run) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "A rotina \"{$this->run->name}\" de \"{$this->run->project->name}\" falhou");
    }

    public function content(): Content
    {
        $project = $this->run->project;
        $reason = (string) $this->run->error;

        return new Content(markdown: 'mail.routines.failed', text: 'mail.routines.failed-text', with: [
            'url' => route('projects.show', ['project' => $project, 'tab' => 'mais', 'section' => ProjectSection::Routines->value]),
            'routine' => $this->run->name,
            'projectName' => $project->name,
            'markdownProjectName' => self::plain($project->name),
            'reason' => $reason,
            'markdownReason' => self::plain($reason),
        ]);
    }
}
