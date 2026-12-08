<?php

declare(strict_types=1);

namespace App\Mail;

use App\Data\Emails\RenderedEmailData;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Symfony\Component\Mime\Email;

/**
 * An email of a generated app, rendered from its template (ADR 0012).
 */
final class AppEmail extends Mailable
{
    public function __construct(private readonly RenderedEmailData $email) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->email->subject);
    }

    public function content(): Content
    {
        $text = $this->email->text;
        $this->withSymfonyMessage(fn (Email $message): Email => $message->text($text));

        return new Content(htmlString: $this->email->html);
    }
}
