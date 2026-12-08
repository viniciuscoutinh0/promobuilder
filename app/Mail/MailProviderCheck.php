<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\MailProvider;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The test an admin sends to themselves before a provider may be put in use (ADR 0012).
 */
final class MailProviderCheck extends Mailable
{
    public function __construct(public MailProvider $provider) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Teste do provedor de e-mail \"{$this->provider->name}\"");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.admin.provider-check');
    }
}
