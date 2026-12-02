<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\FeedbackReason;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\MessageFeedback;
use App\Queries\Feedback\DownvotedAnswersQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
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

    /** @var array{reason: string, days: string} */
    #[Url]
    public array $filters = ['reason' => '', 'days' => '30'];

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
        return app(DownvotedAnswersQuery::class)->handle($this->reason(), $this->days());
    }

    public function render(): View
    {
        $days = $this->days();

        return view('livewire.admin.feedback', [
            'reasons' => FeedbackReason::cases(),
            'periods' => self::PERIODS,
            'reasonLabel' => $this->reason()?->label() ?? 'Todos os motivos',
            'periodLabel' => $days === null ? 'Todo o período' : self::PERIODS[$days],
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
}
