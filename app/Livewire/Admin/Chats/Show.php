<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Chats;

use App\Ai\ActivityLog;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Message;
use App\Models\ProjectFile;
use App\Queries\Admin\Chats\ChatTurnQuery;
use App\Queries\Admin\Chats\ProjectTurnsQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One turn of a chat in depth: the request, what the agent did step by step, what it spent, and
 * the rest of the project's chat around it.
 */
final class Show extends Component
{
    use AuthorizesAdmin;

    #[Locked]
    public int $answerId;

    public function mount(int $answer): void
    {
        $this->answerId = $answer;
        // An unknown id, or a request instead of an answer, is a 404 before anything renders.
        unset($this->turn);
        $this->turn;
    }

    #[Computed]
    public function turn(): Message
    {
        return app(ChatTurnQuery::class)->handle($this->answerId);
    }

    /**
     * @return Collection<int, Message>
     */
    #[Computed]
    public function history(): Collection
    {
        return app(ProjectTurnsQuery::class)->handle($this->turn->project_id);
    }

    /**
     * Calls per tool, most used first.
     *
     * @return list<array{name: string, calls: int, failed: int}>
     */
    #[Computed]
    public function toolCounts(): array
    {
        return collect(ActivityLog::tools($this->turn->activity ?? []))
            ->groupBy('name')
            ->map(fn ($calls, string $name): array => [
                'name' => $name,
                'calls' => $calls->count(),
                'failed' => $calls->where('ok', false)->count(),
            ])
            ->sortByDesc('calls')
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, ProjectFile>
     */
    #[Computed]
    public function attachments(): Collection
    {
        $ids = json_decode((string) $this->turn->request_attachments, true);

        return is_array($ids) && $ids !== []
            ? ProjectFile::query()->where('project_id', $this->turn->project_id)->whereKey($ids)->get(['id', 'name'])
            : new Collection;
    }

    public function render(): View
    {
        return view('livewire.admin.chats.show')->title('Turno #'.$this->answerId.' · Análise dos chats');
    }
}
