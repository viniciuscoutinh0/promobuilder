<?php

declare(strict_types=1);

namespace App\Mail;

use App\Enums\ProjectSection;
use App\Mail\Concerns\EscapesMarkdown;
use App\Models\Project;
use App\Queries\Emails\EmailSendsQuery;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\SentMessage;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * Tells a project's owner that the app's emails are failing, summing up the failures since the first one
 * when it goes out, so a burst becomes one mail (ADR 0012). Goes through the platform mailer, never the
 * apps' provider, so it arrives when that provider is the one down.
 */
final class AppEmailsFailing extends Mailable implements ShouldQueue
{
    use EscapesMarkdown, Queueable, SerializesModels;

    public function __construct(public Project $project, public CarbonImmutable $since) {}

    /**
     * Checked when it goes out: the project may be deleted while the mail waits for its summary.
     */
    public function send($mailer): ?SentMessage
    {
        return $this->project->trashed() ? null : parent::send($mailer);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "E-mails do app \"{$this->project->name}\" não saíram");
    }

    public function content(): Content
    {
        $failures = app(EmailSendsQuery::class)->failuresSince($this->project->id, $this->since);
        $count = $failures->count();
        $lastError = Str::limit((string) $failures->first()?->error, 300);

        return new Content(markdown: 'mail.apps.failing', text: 'mail.apps.failing-text', with: [
            'url' => route('projects.show', ['project' => $this->project, 'tab' => 'mais', 'section' => ProjectSection::Emails->value]),
            'projectName' => $this->project->name,
            'markdownProjectName' => self::plain($this->project->name),
            'summary' => $count === 1 ? '1 e-mail do app não saiu' : "{$count} e-mails do app não saíram",
            'templates' => $failures->pluck('template')->unique()->values()->all(),
            'lastError' => $lastError,
            'markdownLastError' => self::plain($lastError),
        ]);
    }
}
