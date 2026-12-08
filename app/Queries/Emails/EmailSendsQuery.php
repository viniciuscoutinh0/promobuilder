<?php

declare(strict_types=1);

namespace App\Queries\Emails;

use App\Enums\EmailSendStatus;
use App\Models\EmailSend;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * The email log, newest first: one project's or every project's (ADR 0012).
 */
final readonly class EmailSendsQuery
{
    /**
     * @return LengthAwarePaginator<int, EmailSend>
     */
    public function handle(?int $projectId = null, ?EmailSendStatus $status = null, int $perPage = 20, string $pageName = 'page'): LengthAwarePaginator
    {
        return EmailSend::query()
            ->with(['project:id,name', 'user:id,name'])
            ->when($projectId !== null, fn ($query) => $query->where('project_id', $projectId))
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->latest()
            ->orderByDesc('id')
            ->paginate($perPage, pageName: $pageName);
    }

    /**
     * Emails a project had accepted today, the count its daily limit is checked against.
     */
    public function countToday(int $projectId): int
    {
        return EmailSend::query()->where('project_id', $projectId)->where('created_at', '>=', now()->startOfDay())->count();
    }
}
