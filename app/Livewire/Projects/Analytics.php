<?php

declare(strict_types=1);

namespace App\Livewire\Projects;

use App\Data\Analytics\AppAnalyticsData;
use App\Enums\HostKind;
use App\Enums\ProjectKind;
use App\Models\AppPageView;
use App\Models\Project;
use App\Queries\Analytics\AppAnalyticsQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Mais → Análises: visits, people and page views of the published project (docs/design.md, "Análises").
 */
final class Analytics extends Component
{
    public const array PERIODS = [7, 30, 90];

    /** The chart's choices: the field of each day, with its label. */
    public const array METRICS = ['visits' => 'Visitas', 'people' => 'Pessoas', 'page_views' => 'Páginas vistas'];

    #[Locked]
    public Project $project;

    public int $days = 7;

    public string $metric = 'visits';

    /** A department tab, AppAnalyticsQuery::OTHERS, or '' for Todos. */
    public string $department = '';

    public function mount(Project $project): void
    {
        $this->project = $project;
        $this->authorize('viewAnalytics', $project);
    }

    /**
     * Every request: an editor made a viewer stops seeing the numbers in a tab left open.
     */
    public function hydrate(): void
    {
        $this->authorize('viewAnalytics', $this->project);
    }

    public function updatedDays(): void
    {
        if (! in_array($this->days, self::PERIODS, true)) {
            $this->days = self::PERIODS[0];
        }
    }

    public function updatedMetric(): void
    {
        if (! array_key_exists($this->metric, $this->metrics())) {
            $this->metric = 'visits';
        }
    }

    #[Computed]
    public function analytics(): AppAnalyticsData
    {
        return app(AppAnalyticsQuery::class)->handle(
            $this->project,
            $this->days,
            $this->department === '' ? null : $this->department,
            now(AppPageView::TIMEZONE)->toImmutable()->startOfDay(),
        );
    }

    /**
     * A deck has a single page: its page views would only repeat the visits.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function metrics(): array
    {
        return $this->showsPages() ? self::METRICS : array_diff_key(self::METRICS, ['page_views' => true]);
    }

    /**
     * Whole-number ticks while the chart's peak is small, so a count never shows "0,5".
     *
     * @return list<int>|null null leaves the ticks to the chart
     */
    #[Computed]
    public function yTicks(): ?array
    {
        $peak = max(array_column($this->analytics->days, $this->metric) ?: [0]);

        return $peak < 5 ? range(0, max(1, $peak)) : null;
    }

    #[Computed]
    public function showsPages(): bool
    {
        return $this->project->kind !== ProjectKind::Deck;
    }

    #[Computed]
    public function liveUrl(): ?string
    {
        return $this->project->published_version_id === null ? null : HostKind::App->origin($this->project);
    }

    public function render(): View
    {
        return view('livewire.projects.analytics');
    }
}
