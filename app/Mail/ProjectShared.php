<?php

declare(strict_types=1);

namespace App\Mail;

use App\Enums\ProjectRole;
use App\Models\Project;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells a person a project was shared with them, or invites someone who never signed in (ADR 0011).
 * Queued after the commit: a mail that fails never undoes the sharing.
 */
final class ProjectShared extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Project $project,
        public ProjectRole $role,
        public User $sharedBy,
        public bool $invitation = false,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->copy()['subject']);
    }

    public function content(): Content
    {
        $copy = $this->copy();

        return new Content(markdown: 'mail.projects.shared', text: 'mail.projects.shared-text', with: [
            'url' => route('projects.show', $this->project),
            'headline' => $copy['headline'],
            'markdownHeadline' => self::plain($copy['headline']),
            'intro' => $copy['intro'],
        ]);
    }

    /**
     * @return array{subject: string, headline: string, intro: string}
     */
    private function copy(): array
    {
        $by = $this->sharedBy->name;
        $project = $this->project->name;

        return $this->invitation ? [
            'subject' => "{$by} convidou você para \"{$project}\"",
            'headline' => "{$by} convidou você para o projeto {$project}",
            'intro' => 'Entre no PromoBuilder com a sua conta da empresa para começar. O projeto já vai estar lá.',
        ] : [
            'subject' => "{$by} compartilhou \"{$project}\" com você",
            'headline' => "{$by} compartilhou o projeto {$project}",
            'intro' => 'O projeto já aparece na sua lista no PromoBuilder.',
        ];
    }

    /**
     * Names are typed by people: escaped so markdown in them stays text and never becomes a link
     * in a mail from the company sender.
     */
    private static function plain(string $text): string
    {
        return (string) preg_replace('/([\\\\`*_{}\[\]()#+\-.!|<>~])/', '\\\\$1', $text);
    }
}
