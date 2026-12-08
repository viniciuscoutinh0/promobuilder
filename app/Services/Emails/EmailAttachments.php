<?php

declare(strict_types=1);

namespace App\Services\Emails;

use App\Data\Emails\EmailAttachmentData;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The files an app attaches to an email: checked by their content, kept on disk only until the
 * email is sent or gives up, and never in the database or the queue (ADR 0012).
 */
final readonly class EmailAttachments
{
    public const int MAX_FILES = 3;

    public const int MAX_TOTAL_BYTES = 5 * 1024 * 1024;

    /** Extension => content types its content may have, as finfo reads them. */
    public const array TYPES = [
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    ];

    /** Sent with the file: the declared or sniffed type could not be trusted by a mail client. */
    private const array MIME = [
        'pdf' => 'application/pdf',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'csv' => 'text/csv',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    /**
     * Why a file cannot go, or null when it can.
     */
    public function refusal(string $filename, string $contents): ?string
    {
        $extension = mb_strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $allowed = self::TYPES[$extension] ?? null;

        if ($allowed === null) {
            return "{$filename}: only ".implode(', ', array_keys(self::TYPES)).' files can be attached.';
        }

        $type = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);

        return in_array($type, $allowed, true) ? null : "{$filename}: the content is not a .{$extension} file.";
    }

    /**
     * A name safe for a mail client and a disk: no folders, no control characters.
     */
    public function safeName(string $filename): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', '_', basename(str_replace('\\', '/', $filename))));

        return Str::limit($name === '' ? 'anexo' : $name, 150, '');
    }

    /**
     * Keeps the files of a send until its job runs.
     *
     * @param  list<array{filename: string, contents: string}>  $files
     * @return list<EmailAttachmentData>
     */
    public function store(string $sendId, array $files): array
    {
        $stored = [];
        foreach ($files as $index => $file) {
            $name = $this->safeName($file['filename']);
            $path = "{$this->folder($sendId)}/{$index}";
            Storage::disk('local')->put($path, $file['contents']);
            $extension = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $stored[] = new EmailAttachmentData($name, self::MIME[$extension] ?? 'application/octet-stream', strlen($file['contents']), $path);
        }

        return $stored;
    }

    public function forget(string $sendId): void
    {
        Storage::disk('local')->deleteDirectory($this->folder($sendId));
    }

    private function folder(string $sendId): string
    {
        return "email-attachments/{$sendId}";
    }
}
