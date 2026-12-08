<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Exceptions\Mail\MailProviderFailed;
use App\Models\MailProvider;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\MailManager;
use Throwable;

/**
 * Sends a mail through a provider configured in the database, never through the platform's MAIL_* mailer (ADR 0012).
 */
final readonly class ProviderMailer
{
    public function __construct(private MailManager $mail) {}

    /**
     * Sends at once and returns the provider's message id.
     *
     * @throws MailProviderFailed
     */
    public function send(MailProvider $provider, Mailable $mail): ?string
    {
        try {
            return $this->mailer($provider)->send($mail)?->getMessageId();
        } catch (Throwable $exception) {
            throw MailProviderFailed::because($provider, $exception);
        }
    }

    /**
     * Tests swap this for a mailer over the array transport.
     */
    public function mailer(MailProvider $provider): Mailer
    {
        $mailer = $this->mail->build($provider->mailerConfig());
        $mailer->alwaysFrom($provider->from_address);

        return $mailer;
    }
}
