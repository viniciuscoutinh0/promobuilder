<?php

declare(strict_types=1);

namespace App\Actions\Apps\Emails;

use App\Models\EmailSend;
use App\Services\Emails\EmailAttachments;

/**
 * Keeps the email log for RETENTION_DAYS, and deletes attachments whose job never ran (ADR 0012).
 */
final readonly class PruneEmailSends
{
    public const int RETENTION_DAYS = 90;

    /** Attachments older than this belong to a job that will not run anymore. */
    private const int ORPHAN_ATTACHMENT_HOURS = 24;

    public function __construct(private EmailAttachments $attachments) {}

    /**
     * @return int log entries deleted
     */
    public function handle(): int
    {
        $deleted = EmailSend::query()->where('created_at', '<', now()->subDays(self::RETENTION_DAYS))->delete();

        $this->attachments->forgetAbandoned(now()->subHours(self::ORPHAN_ATTACHMENT_HOURS));

        return $deleted;
    }
}
