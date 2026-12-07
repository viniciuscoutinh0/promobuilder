<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Chats;

use App\Ai\ActivityLog;
use App\Data\Admin\ChatTurnData;
use App\Data\Admin\ChatTurnFiltersData;
use App\Enums\MessageRole;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Message;
use App\Models\ProjectFile;
use App\Queries\Admin\Chats\ChatTurns;
use App\Queries\Admin\Chats\ChatTurnTotalsQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * One turn of a chat in depth: the request, what the agent did step by step, what it spent, and
 * the rest of the project's chat around it.
 */
final class Show extends Component
{
    use AuthorizesAdmin;

    public Message $answer;

    public function mount(Message $answer): void
    {
        abort_unless($answer->role === MessageRole::Assistant, 404);

        $this->answer = $answer->load('skillsUsed:id,title');
    }

    #[Computed]
    public function turn(): ChatTurnData
    {
        return app(ChatTurns::class)->find($this->answer->id);
    }

    /**
     * @return BaseCollection<int, ChatTurnData>
     */
    #[Computed]
    public function history(): BaseCollection
    {
        return app(ChatTurns::class)->forProject($this->answer->project_id);
    }

    #[Computed]
    public function projectCost(): ?float
    {
        return app(ChatTurnTotalsQuery::class)->handle(new ChatTurnFiltersData(projectId: $this->answer->project_id))->knownCost();
    }

    /**
     * @return list<array{name: string, calls: int, failed: int}>
     */
    #[Computed]
    public function toolCounts(): array
    {
        return ActivityLog::toolCounts($this->answer->activity ?? []);
    }

    /**
     * @return Collection<int, ProjectFile>
     */
    #[Computed]
    public function attachments(): Collection
    {
        $ids = $this->turn->requestId === null ? [] : (Message::query()->find($this->turn->requestId, ['id', 'attachments'])?->attachments ?? []);

        return $ids === []
            ? new Collection
            : ProjectFile::query()->where('project_id', $this->answer->project_id)->whereKey($ids)->get(['id', 'name']);
    }

    public function render(): View
    {
        return view('livewire.admin.chats.show')->title('Turno #'.$this->answer->id.' · Análise dos chats');
    }
}
