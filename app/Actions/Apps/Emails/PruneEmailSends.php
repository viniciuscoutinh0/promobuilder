<?php

declare(strict_types=1);

namespace App\Actions\Apps\Emails;

use App\Models\EmailSend;
use Illuminate\Support\Facades\Storage;

/**
 * Keeps the email log for RETENTION_DAYS, and deletes attachments whose job never ran (ADR 0012).
 */
final readonly class PruneEmailSends
{
    public const int RETENTION_DAYS = 90;

    /** Attachments older than this belong to a job that will not run anymore. */
    public const int ORPHAN_ATTACHMENT_HOURS = 24;

    /**
     * @return int log entries deleted
     */
    public function handle(): int
    {
        $deleted = EmailSend::query()->where('created_at', '<', now()->subDays(self::RETENTION_DAYS))->delete();

        $disk = Storage::disk('local');
        $before = now()->subHours(self::ORPHAN_ATTACHMENT_HOURS)->getTimestamp();
        foreach ($disk->directories('email-attachments') as $folder) {
            $files = $disk->allFiles($folder);
            if ($files === [] || max(array_map($disk->lastModified(...), $files)) < $before) {
                $disk->deleteDirectory($folder);
            }
        }

        return $deleted;
    }
}
