<?php

declare(strict_types=1);

namespace App\Actions\Apps\Emails;

use App\Data\Emails\RenderedEmailData;
use App\Enums\AppEnvironment;
use App\Enums\EmailSendStatus;
use App\Exceptions\Mail\MailProviderFailed;
use App\Mail\AppEmail;
use App\Models\EmailSend;
use App\Models\MailSettings;
use App\Services\Mail\ProviderMailer;

/**
 * Sends a queued app email, after checking again that it is still allowed: the owner may have
 * turned the emails off or an admin changed the domains since it was accepted (ADR 0012).
 */
final readonly class DeliverAppEmail
{
    public function __construct(private ProviderMailer $mailer) {}

    /**
     * @throws MailProviderFailed the job retries it
     */
    public function handle(string $sendId, RenderedEmailData $email): void
    {
        $send = EmailSend::query()->with(['project:id,name,emails_enabled_at', 'user:id,name,email'])->find($sendId);

        // Deleted with its project, or already handled by an earlier run.
        if ($send === null || $send->status->isFinal()) {
            return;
        }

        $settings = MailSettings::current();
        $provider = $settings->provider()->first();
        $reason = match (true) {
            ! $send->project->emailsEnabled() => 'The project owner turned the emails off.',
            $provider === null => 'No mail provider is in use.',
            $send->environment === AppEnvironment::Preview && $send->user === null => 'The person who tested the preview no longer exists.',
            $send->environment === AppEnvironment::Production && array_filter($send->allRecipients(), fn (string $email): bool => ! $settings->allows($email)) !== [] => 'A recipient is no longer in the allowed domains.',
            default => null,
        };

        if ($reason !== null) {
            $send->update(['status' => EmailSendStatus::Canceled, 'error' => $reason]);

            return;
        }

        $mail = (new AppEmail($email))->from($provider->from_address, $send->project->name);
        if ($send->environment === AppEnvironment::Preview) {
            $mail->to($send->user->email, $send->user->name);
        } else {
            $mail->to($send->recipients['to'] ?? [])->cc($send->recipients['cc'] ?? [])->bcc($send->recipients['bcc'] ?? []);
            if ($send->reply_to !== null) {
                $mail->replyTo($send->reply_to);
            }
        }

        $messageId = $this->mailer->send($provider, $mail);

        $send->update(['status' => EmailSendStatus::Sent, 'provider_message_id' => $messageId, 'sent_at' => now(), 'error' => null]);
    }
}
