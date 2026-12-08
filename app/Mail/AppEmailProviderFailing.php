<?php

declare(strict_types=1);

namespace App\Mail;

use App\Mail\Concerns\EscapesMarkdown;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the admins the apps' emails are failing in several projects at once, which points at the
 * provider rather than at one app (ADR 0012). Goes through the platform mailer.
 */
final class AppEmailProviderFailing extends Mailable implements ShouldQueue
{
    use EscapesMarkdown, Queueable, SerializesModels;

    public function __construct(
        public int $failures,
        public int $projects,
        public int $minutes,
        public ?string $providerName,
        public string $lastError,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'O provedor de e-mail dos apps está falhando');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.admin.provider-failing', text: 'mail.admin.provider-failing-text', with: [
            'url' => route('admin.emails'),
            'summary' => "{$this->failures} e-mails falharam em {$this->projects} projetos nos últimos {$this->minutes} minutos.",
            'provider' => $this->providerName ?? 'nenhum',
            'markdownProvider' => self::plain($this->providerName ?? 'nenhum'),
            'markdownLastError' => self::plain($this->lastError),
        ]);
    }
}
