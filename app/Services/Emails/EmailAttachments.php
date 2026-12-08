<?php

declare(strict_types=1);

namespace App\Services\Emails;

use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The files an app attaches to an email: checked by their content, kept on disk only until the
 * email is sent or gives up, and never in the database or the queue (ADR 0012). The send's log
 * keeps each file's name and size; the file at index n of that list is n in the send's folder.
 */
final readonly class EmailAttachments
{
    public const int MAX_FILES = 3;

    public const int MAX_TOTAL_BYTES = 5 * 1024 * 1024;

    /** Extension => content types its content may have, as finfo reads them; the first is the one sent. */
    public const array TYPES = [
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    ];

    private const string DISK = 'local';

    private const string ROOT = 'email-attachments';

    /**
     * Why these files cannot go together, or null when they can.
     *
     * @param  list<array{filename: string, contents: string}>  $files
     */
    public function refusal(array $files): ?string
    {
        if (array_sum(array_map(fn (array $file): int => strlen($file['contents']), $files)) > self::MAX_TOTAL_BYTES) {
            return 'Attachments may have up to '.(self::MAX_TOTAL_BYTES / 1024 / 1024).' MB together.';
        }

        foreach ($files as ['filename' => $filename, 'contents' => $contents]) {
            $extension = mb_strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            $allowed = self::TYPES[$extension] ?? null;

            if ($allowed === null) {
                return "{$filename}: only ".implode(', ', array_keys(self::TYPES)).' files can be attached.';
            }

            if (! in_array((string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents), $allowed, true)) {
                return "{$filename}: the content is not a .{$extension} file.";
            }
        }

        return null;
    }

    /**
     * @param  list<array{filename: string, contents: string}>  $files
     * @return list<array{filename: string, size: int}> what the send's log keeps of them
     */
    public function store(string $sendId, array $files): array
    {
        $logged = [];
        foreach (array_values($files) as $index => $file) {
            Storage::disk(self::DISK)->put($this->path($sendId, $index), $file['contents']);
            $logged[] = ['filename' => $this->safeName($file['filename']), 'size' => strlen($file['contents'])];
        }

        return $logged;
    }

    /**
     * @param  list<array{filename: string, size: int}>  $logged  the send's log of its files
     */
    public function attachTo(Mailable $mail, string $sendId, array $logged): void
    {
        foreach (array_values($logged) as $index => $file) {
            $type = self::TYPES[mb_strtolower(pathinfo($file['filename'], PATHINFO_EXTENSION))][0] ?? 'application/octet-stream';
            $mail->attachFromStorageDisk(self::DISK, $this->path($sendId, $index), $file['filename'], ['mime' => $type]);
        }
    }

    public function forget(string $sendId): void
    {
        Storage::disk(self::DISK)->deleteDirectory($this->folder($sendId));
    }

    /**
     * Deletes the files of sends whose job will not run anymore: nothing written since $before.
     */
    public function forgetAbandoned(CarbonInterface $before): void
    {
        $disk = Storage::disk(self::DISK);
        foreach ($disk->directories(self::ROOT) as $folder) {
            $files = $disk->allFiles($folder);
            if ($files === [] || max(array_map($disk->lastModified(...), $files)) < $before->getTimestamp()) {
                $disk->deleteDirectory($folder);
            }
        }
    }

    private function path(string $sendId, int $index): string
    {
        return "{$this->folder($sendId)}/{$index}";
    }

    private function folder(string $sendId): string
    {
        return self::ROOT."/{$sendId}";
    }

    /**
     * A name safe for a mail client and a disk: no folders, no control characters.
     */
    private function safeName(string $filename): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', '_', basename(str_replace('\\', '/', $filename))));

        $name = $name === '' ? 'anexo' : $name;
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $suffix = $extension === '' ? '' : ".{$extension}";

        return Str::limit(mb_substr($name, 0, mb_strlen($name) - mb_strlen($suffix)), 150 - mb_strlen($suffix), '').$suffix;
    }
}
