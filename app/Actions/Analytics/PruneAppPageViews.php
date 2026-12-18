<?php

declare(strict_types=1);

namespace App\Actions\Analytics;

use App\Models\AppPageView;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Keeps 90 days of page views: older days leave their totals in app_daily_analytics, then go.
 */
final readonly class PruneAppPageViews
{
    /**
     * @return int the page views deleted
     */
    public function handle(CarbonImmutable $today): int
    {
        $before = $today->subDays(AppPageView::KEEP_DAYS)->toDateString();

        return DB::transaction(function () use ($before): int {
            $totals = AppPageView::query()
                ->where('day', '<', $before)
                ->groupBy('project_id', 'day')
                ->selectRaw('project_id, day, sum(starts_visit) as visits, count(distinct user_id) as people, count(distinct visitor) as anonymous, count(*) as page_views')
                ->toBase()
                ->get()
                ->map(fn (object $row): array => (array) $row)
                ->all();

            DB::table('app_daily_analytics')->upsert($totals, ['project_id', 'day'], ['visits', 'people', 'anonymous', 'page_views']);

            return AppPageView::query()->where('day', '<', $before)->delete();
        });
    }
}
