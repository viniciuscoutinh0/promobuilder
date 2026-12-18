<?php

declare(strict_types=1);

namespace App\Data\Analytics;

/**
 * What Mais → Análises shows for one period and department (docs/design.md, "Análises").
 */
final readonly class AppAnalyticsData
{
    /**
     * @param  list<array{date: string, visits: int, people: int, page_views: int}>  $days  every day of the period, oldest first
     * @param  list<array{path: string, views: int}>  $pages  the most viewed pages
     * @param  list<array{name: string, visits: int}>  $departments  the department tabs after Todos
     * @param  string|null  $department  the tab applied; null for Todos
     */
    public function __construct(
        public int $visits,
        public int $people,
        /** Anonymous visitors of a public app (ADR 0024), apart from people. */
        public int $anonymous,
        public int $pageViews,
        public array $days,
        public array $pages,
        public array $departments,
        public ?string $department,
    ) {}

    /**
     * The period's total of a chart field: visits, people or page_views.
     */
    public function total(string $field): int
    {
        return match ($field) {
            'people' => $this->people,
            'page_views' => $this->pageViews,
            default => $this->visits,
        };
    }
}
