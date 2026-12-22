<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Chats;

use App\Data\Admin\ChatProjectData;
use App\Data\Admin\ChatTurnData;
use App\Data\Admin\ChatTurnFiltersData;
use App\Data\Admin\ChatTurnTotalsData;
use App\Enums\MessageRole;
use App\Enums\TurnKind;
use App\Enums\TurnSort;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\AgentSkill;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use App\Queries\Admin\Chats\ChatProjectsQuery;
use App\Queries\Admin\Chats\ChatTurns;
use App\Queries\Admin\Chats\ChatTurnTotalsQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Every turn of every chat, with what it spent: the admin's chat analysis.
 */
#[Title('Análise dos chats')]
final class Index extends Component
{
    use AuthorizesAdmin;
    use WithPagination;

    /** The checkbox of the menu, and how the list heading names it when it is on. */
    public const string ONLY_PROBLEMS = 'Só com erro ou correção';

    public const array PERIODS = [1 => 'Últimas 24 horas', 7 => 'Últimos 7 dias', 30 => 'Últimos 30 dias', 90 => 'Últimos 90 dias'];

    /** @var array{days: string, user: string, project: string, model: string, skill: string, kind: string, problems: bool, sort: string} */
    #[Url]
    public array $filters = ChatTurnFiltersData::DEFAULTS;

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'filters')) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->filters = ChatTurnFiltersData::cleared($this->filters);
        $this->resetPage();
    }

    /**
     * Opens the chats of a project in the list beside it; null opens every project's.
     */
    public function selectProject(?int $projectId): void
    {
        $this->filters['project'] = $projectId === null ? '' : (string) $projectId;
        $this->resetPage();
    }

    /**
     * @return BaseCollection<int, ChatProjectData>
     */
    #[Computed]
    public function chatProjects(): BaseCollection
    {
        return app(ChatProjectsQuery::class)->handle($this->filterData());
    }

    /**
     * The sums of the "every project" row, over the projects the list shows.
     *
     * @return array{turns: int, failed: int, cost: ?float}
     */
    #[Computed]
    public function allProjects(): array
    {
        $priced = $this->chatProjects->whereNotNull('cost');

        return [
            'turns' => (int) $this->chatProjects->sum('turns'),
            'failed' => (int) $this->chatProjects->sum('failed'),
            'cost' => $priced->isEmpty() ? null : (float) $priced->sum('cost'),
        ];
    }

    /**
     * The name of the open project, also when it has no turn the other filters keep.
     */
    #[Computed]
    public function openProjectName(): ?string
    {
        $projectId = $this->filterData()->projectId;

        return $projectId === null ? null : (Project::withTrashed()->whereKey($projectId)->value('name') ?? 'Projeto excluído');
    }

    /**
     * @return LengthAwarePaginator<int, ChatTurnData>
     */
    #[Computed]
    public function turns(): LengthAwarePaginator
    {
        return app(ChatTurns::class)->page($this->filterData());
    }

    #[Computed]
    public function totals(): ChatTurnTotalsData
    {
        return app(ChatTurnTotalsQuery::class)->handle($this->filterData());
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        return User::query()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @return BaseCollection<int, string>
     */
    #[Computed]
    public function models(): BaseCollection
    {
        return Message::query()
            ->where('role', MessageRole::Assistant->value)
            ->whereNotNull('model')
            ->distinct()
            ->orderBy('model')
            ->pluck('model');
    }

    /**
     * Every catalog skill, also turned off ones: old answers may have followed them.
     *
     * @return Collection<int, AgentSkill>
     */
    #[Computed]
    public function skills(): Collection
    {
        return AgentSkill::query()->orderBy('title')->get(['id', 'title']);
    }

    public function render(): View
    {
        return view('livewire.admin.chats.index', [
            'periods' => self::PERIODS,
            'kinds' => TurnKind::cases(),
            'sorts' => TurnSort::cases(),
            'activeFilters' => $activeFilters = $this->activeFilterLabels(),
            'heading' => implode(' · ', array_filter([$this->openProjectName, ...$activeFilters])) ?: 'Todos os turnos',
            'openProjectId' => $openProjectId = $this->filterData()->projectId,
            // The open project stays in the list, picked, when the other filters leave it without turns.
            'openProjectUnlisted' => $openProjectId !== null && ! $this->chatProjects->contains('projectId', $openProjectId),
        ]);
    }

    /**
     * What each filter of the menu in use keeps, in its order, so the list can name them.
     *
     * @return list<string>
     */
    private function activeFilterLabels(): array
    {
        $filters = $this->filterData();

        return array_values(array_filter([
            $filters->userId === null ? null : $this->users->firstWhere('id', $filters->userId)?->name,
            $filters->model,
            $filters->skillId === null ? null : $this->skills->firstWhere('id', $filters->skillId)?->title,
            $filters->kind?->label(),
            $filters->onlyProblems ? self::ONLY_PROBLEMS : null,
        ]));
    }

    private function filterData(): ChatTurnFiltersData
    {
        return ChatTurnFiltersData::fromFilters($this->filters);
    }
}
