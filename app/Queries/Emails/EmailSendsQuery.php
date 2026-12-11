<?php

declare(strict_types=1);

namespace App\Queries\Emails;

use App\Enums\AppEnvironment;
use App\Enums\EmailSendStatus;
use App\Models\DeckSchedule;
use App\Models\EmailSend;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The email log, newest first: one project's or every project's (ADR 0012).
 */
final readonly class EmailSendsQuery
{
    /**
     * @return LengthAwarePaginator<int, EmailSend>
     */
    public function handle(?int $projectId, ?EmailSendStatus $status, int $perPage, string $pageName): LengthAwarePaginator
    {
        return EmailSend::query()
            ->with('project:id,name')
            ->when($projectId !== null, fn ($query) => $query->where('project_id', $projectId))
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->latest()
            ->orderByDesc('id')
            ->paginate($perPage, pageName: $pageName);
    }

    /**
     * Emails a project had accepted today in the company's time zone, the count its daily limit is checked against.
     */
    public function countToday(int $projectId): int
    {
        return EmailSend::query()->where('project_id', $projectId)->where('created_at', '>=', now(DeckSchedule::TIMEZONE)->startOfDay()->utc())->count();
    }

    /**
     * A project's published-app emails that failed since a moment, newest first; preview failures never count.
     *
     * @return Collection<int, EmailSend>
     */
    public function failuresSince(int $projectId, CarbonInterface $since): Collection
    {
        return $this->failures($since)->where('project_id', $projectId)->latest('updated_at')->get(['id', 'template', 'error', 'updated_at']);
    }

    /**
     * Published-app emails that failed since a moment across every project, and in how many projects.
     *
     * @return array{failures: int, projects: int}
     */
    public function failuresAcrossProjects(CarbonInterface $since): array
    {
        $row = $this->failures($since)->selectRaw('count(*) as failures, count(distinct project_id) as projects')->toBase()->first();

        return ['failures' => (int) ($row->failures ?? 0), 'projects' => (int) ($row->projects ?? 0)];
    }

    /**
     * @return Builder<EmailSend>
     */
    private function failures(CarbonInterface $since): Builder
    {
        return EmailSend::query()
            ->where('status', EmailSendStatus::Failed)
            ->where('environment', AppEnvironment::Production)
            ->where('updated_at', '>=', $since);
    }
}
