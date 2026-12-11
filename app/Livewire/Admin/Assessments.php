<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\AiLevel;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\AiAssessment;
use App\Queries\Assessments\LatestAssessmentsQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Who took the AI assessment and the level they got, to follow the onboarding.
 */
#[Title('Níveis em IA')]
final class Assessments extends Component
{
    use AuthorizesAdmin;
    use WithPagination;

    /** @var array{level: string} */
    #[Url]
    public array $filters = ['level' => ''];

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'filters')) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, AiAssessment>
     */
    #[Computed]
    public function assessments(): LengthAwarePaginator
    {
        return app(LatestAssessmentsQuery::class)->handle(AiLevel::tryFrom((string) ($this->filters['level'] ?? '')));
    }

    public function render(): View
    {
        return view('livewire.admin.assessments', ['levels' => AiLevel::cases()]);
    }
}
