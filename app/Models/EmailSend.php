<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AppEnvironment;
use App\Enums\EmailSendStatus;
use Database\Factories\EmailSendFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An email an app asked to send: who to, which template and what happened, never the body (ADR 0012).
 */
final class EmailSend extends Model
{
    /** @use HasFactory<EmailSendFactory> */
    use HasFactory;

    use HasUlids;

    /**
     * Also a deleted project: its history and the reports still name it.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return list<string>
     */
    public function allRecipients(): array
    {
        return [...$this->recipients['to'] ?? [], ...$this->recipients['cc'] ?? [], ...$this->recipients['bcc'] ?? []];
    }

    protected function casts(): array
    {
        return [
            'environment' => AppEnvironment::class,
            'status' => EmailSendStatus::class,
            'recipients' => 'array',
            'attachments' => 'array',
            'sent_at' => 'datetime',
        ];
    }
}
