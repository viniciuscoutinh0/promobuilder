<?php

declare(strict_types=1);

namespace App\Actions\Apps\Emails;

use App\Enums\EmailSendStatus;
use App\Models\EmailSend;
use App\Services\Emails\EmailAttachments;
use Illuminate\Support\Str;
use Throwable;

/**
 * An app email whose retries ran out (ADR 0012).
 */
final readonly class FailAppEmail
{
    public function __construct(private EmailAttachments $attachments) {}

    public function handle(string $sendId, Throwable $exception): void
    {
        $this->attachments->forget($sendId);
        $send = EmailSend::query()->find($sendId);

        if ($send === null || $send->status->isFinal()) {
            return;
        }

        $send->update(['status' => EmailSendStatus::Failed, 'error' => Str::limit($exception->getMessage(), 1000)]);
    }
}
