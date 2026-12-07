<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Chats;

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
use App\Queries\Admin\Chats\ChatTurnsQuery;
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

    public const array PERIODS = [1 => 'Últimas 24 horas', 7 => 'Últimos 7 dias', 30 => 'Últimos 30 dias', 90 => 'Últimos 90 dias'];

    private const array DEFAULT_FILTERS = ['days' => '30', 'user' => '', 'project' => '', 'model' => '', 'skill' => '', 'kind' => '', 'problems' => false, 'sort' => 'recent'];

    /** @var array{days: string, user: string, project: string, model: string, skill: string, kind: string, problems: bool, sort: string} */
    #[Url]
    public array $filters = self::DEFAULT_FILTERS;

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'filters')) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->filters = [...self::DEFAULT_FILTERS, 'days' => $this->filters['days'], 'sort' => $this->filters['sort']];
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Message>
     */
    #[Computed]
    public function turns(): LengthAwarePaginator
    {
        return app(ChatTurnsQuery::class)->handle($this->filterData());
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
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return Project::query()->orderBy('name')->get(['id', 'name']);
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
            'filtered' => array_diff_key(self::DEFAULT_FILTERS, ['days' => 0, 'sort' => 0]) != array_diff_key($this->filters, ['days' => 0, 'sort' => 0]),
        ]);
    }

    private function filterData(): ChatTurnFiltersData
    {
        return ChatTurnFiltersData::fromFilters($this->filters);
    }
}
