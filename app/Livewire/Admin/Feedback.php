<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\FeedbackReason;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\AgentSkill;
use App\Models\MessageFeedback;
use App\Queries\Feedback\DownvotedAnswersQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Thumbs down on the agent's answers, to find problems worth turning into agent rules (ADR 0004).
 */
#[Title('Feedback da IA')]
final class Feedback extends Component
{
    use AuthorizesAdmin;
    use WithPagination;

    private const array PERIODS = [7 => 'Últimos 7 dias', 30 => 'Últimos 30 dias', 90 => 'Últimos 90 dias'];

    private const string ALL_REASONS = 'Todos os motivos';

    private const string ALL_TIME = 'Todo o período';

    /** @var array{reason: string, days: string, skill: string} */
    #[Url]
    public array $filters = ['reason' => '', 'days' => '30', 'skill' => ''];

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'filters')) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, MessageFeedback>
     */
    #[Computed]
    public function downvotes(): LengthAwarePaginator
    {
        return app(DownvotedAnswersQuery::class)->handle($this->reason(), $this->days(), $this->skill()?->id);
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
        $days = $this->days();

        return view('livewire.admin.feedback', [
            'reasons' => FeedbackReason::cases(),
            'periods' => self::PERIODS,
            'allReasons' => self::ALL_REASONS,
            'allTime' => self::ALL_TIME,
            'reasonLabel' => $this->reason()?->label() ?? self::ALL_REASONS,
            'periodLabel' => $days === null ? self::ALL_TIME : self::PERIODS[$days],
            'skillLabel' => $this->skill()?->title,
        ]);
    }

    private function reason(): ?FeedbackReason
    {
        return FeedbackReason::tryFrom($this->filters['reason'] ?? '');
    }

    private function days(): ?int
    {
        $days = (int) ($this->filters['days'] ?? 0);

        return array_key_exists($days, self::PERIODS) ? $days : null;
    }

    private function skill(): ?AgentSkill
    {
        $id = $this->filters['skill'] ?? '';

        return is_string($id) && ctype_digit($id) ? $this->skills->firstWhere('id', (int) $id) : null;
    }
}
