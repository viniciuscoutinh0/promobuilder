<?php

declare(strict_types=1);

namespace App\Livewire\Emails;

use App\Enums\EmailSendStatus;
use App\Models\EmailSend;
use App\Models\Project;
use App\Queries\Emails\EmailSendsQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The log of the apps' emails, by status: one project's for people who see it, every project's for
 * the admins (ADR 0012).
 */
final class SendLog extends Component
{
    use WithPagination;

    /** Null: every project's emails, for the admins. */
    #[Locked]
    public ?Project $project = null;

    /** EmailSendStatus value, or '' for every status. */
    public string $status = '';

    /** Project id when filtering every project's log, or '' for all of them. */
    public string $projectFilter = '';

    public function mount(?Project $project = null): void
    {
        $this->project = $project;
        $this->authorizeViewer();
    }

    public function hydrate(): void
    {
        $this->authorizeViewer();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'projectFilter'], true)) {
            $this->resetPage('envios');
        }
    }

    /**
     * Projects that sent something, to filter every project's log by.
     *
     * @return Collection<int, Project>
     */
    #[Computed]
    public function sendingProjects(): Collection
    {
        return Project::withTrashed()
            ->whereIn('id', EmailSend::query()->select('project_id'))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @return LengthAwarePaginator<int, EmailSend>
     */
    #[Computed]
    public function sends(): LengthAwarePaginator
    {
        $projectId = $this->project?->id ?? (ctype_digit($this->projectFilter) ? (int) $this->projectFilter : null);

        return app(EmailSendsQuery::class)->handle($projectId, EmailSendStatus::tryFrom($this->status), 15, 'envios');
    }

    public function render(): View
    {
        return view('livewire.emails.send-log', ['statuses' => EmailSendStatus::cases()]);
    }

    private function authorizeViewer(): void
    {
        $this->project === null ? $this->authorize('admin') : $this->authorize('view', $this->project);
    }
}
