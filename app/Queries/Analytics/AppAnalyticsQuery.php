<?php

declare(strict_types=1);

namespace App\Queries\Analytics;

use App\Data\Analytics\AppAnalyticsData;
use App\Models\AppPageView;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Visits, people and page views of a published app over the last days (docs/design.md, "Análises").
 * A department is a tab only with 3 people or more in the period, so a tab never points at someone;
 * the rest goes into Outros, under the same rule. Anonymous visitors of a public app (ADR 0024) count
 * only in Todos, apart from people.
 */
final readonly class AppAnalyticsQuery
{
    /** The Outros tab: never a department name, which is plain text from Entra. */
    public const string OTHERS = '*';

    private const int MIN_PEOPLE = 3;

    private const int MAX_DEPARTMENTS = 5;

    private const int TOP_PAGES = 10;

    public function handle(Project $project, int $days, ?string $department, CarbonImmutable $today): AppAnalyticsData
    {
        $first = $today->subDays($days - 1);
        $period = fn (): Builder => AppPageView::query()
            ->where('project_id', $project->id)
            ->whereBetween('day', [$first->toDateString(), $today->toDateString()]);

        $tabs = $period()
            ->whereNotNull('department')
            ->groupBy('department')
            ->selectRaw('department, count(distinct user_id) as people, sum(starts_visit) as visits')
            ->get()
            ->filter(fn (AppPageView $group): bool => (int) $group->getAttribute('people') >= self::MIN_PEOPLE)
            ->sortByDesc(fn (AppPageView $group): int => (int) $group->getAttribute('visits'))
            ->take(self::MAX_DEPARTMENTS)
            ->map(fn (AppPageView $group): array => ['name' => (string) $group->getAttribute('department'), 'visits' => (int) $group->getAttribute('visits')])
            ->values()
            ->all();

        $named = array_column($tabs, 'name');
        $others = fn (Builder $query): Builder => $query->whereNotNull('user_id')
            ->where(fn (Builder $query) => $query->whereNull('department')->orWhereNotIn('department', $named));

        if ($others($period())->distinct()->count('user_id') >= self::MIN_PEOPLE) {
            $tabs[] = ['name' => self::OTHERS, 'visits' => $others($period())->where('starts_visit', true)->count()];
        }

        // A department that is no tab (the period changed, or a hand-made link) shows Todos.
        $department = in_array($department, array_column($tabs, 'name'), true) ? $department : null;
        $scoped = fn (): Builder => match ($department) {
            null => $period(),
            self::OTHERS => $others($period()),
            default => $period()->where('department', $department),
        };

        $totals = $scoped()->selectRaw('count(*) as page_views, coalesce(sum(starts_visit), 0) as visits, count(distinct user_id) as people, count(distinct visitor) as anonymous')->toBase()->first();
        $perDay = $scoped()
            ->groupBy('day')
            ->selectRaw('day, count(*) as page_views, sum(starts_visit) as visits, count(distinct user_id) as people')
            ->toBase()
            ->get()
            ->keyBy('day');

        return new AppAnalyticsData(
            visits: (int) $totals->visits,
            people: (int) $totals->people,
            anonymous: (int) $totals->anonymous,
            pageViews: (int) $totals->page_views,
            days: array_map(function (int $offset) use ($first, $perDay): array {
                $date = $first->addDays($offset)->toDateString();
                $row = $perDay->get($date);

                return ['date' => $date, 'visits' => (int) ($row->visits ?? 0), 'people' => (int) ($row->people ?? 0), 'page_views' => (int) ($row->page_views ?? 0)];
            }, range(0, $days - 1)),
            pages: $scoped()
                ->groupBy('path')
                ->selectRaw('path, count(*) as views')
                ->orderByDesc('views')
                ->orderBy('path')
                ->limit(self::TOP_PAGES)
                ->toBase()
                ->get()
                ->map(fn (object $row): array => ['path' => (string) $row->path, 'views' => (int) $row->views])
                ->all(),
            departments: $tabs,
            department: $department,
        );
    }
}
