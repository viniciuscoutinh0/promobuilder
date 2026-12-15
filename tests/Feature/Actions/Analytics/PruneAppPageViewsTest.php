<?php

declare(strict_types=1);

use App\Actions\Analytics\PruneAppPageViews;
use App\Models\AppPageView;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

function oldView(Project $project, User $user, string $day, bool $startsVisit = true): void
{
    AppPageView::query()->create(['project_id' => $project->id, 'user_id' => $user->id, 'department' => null, 'path' => '/', 'day' => $day, 'starts_visit' => $startsVisit, 'viewed_at' => $day.' 12:00:00']);
}

it('rolls page views past 90 days into daily totals and deletes them', function (): void {
    $project = Project::factory()->create();
    [$ana, $bia] = User::factory()->count(2)->create();
    oldView($project, $ana, '2026-09-10');
    oldView($project, $ana, '2026-09-10', startsVisit: false);
    oldView($project, $bia, '2026-09-10');
    oldView($project, $ana, '2026-09-16'); // the last day kept: 90 days back from 2026-12-15

    $pruned = app(PruneAppPageViews::class)->handle(CarbonImmutable::parse('2026-12-15'));

    expect($pruned)->toBe(3)
        ->and(AppPageView::query()->pluck('day')->all())->toBe(['2026-09-16'])
        ->and((array) DB::table('app_daily_analytics')->sole())->toMatchArray(['project_id' => $project->id, 'day' => '2026-09-10', 'visits' => 2, 'people' => 2, 'page_views' => 3]);
});

it('runs twice without counting a day twice', function (): void {
    $project = Project::factory()->create();
    oldView($project, User::factory()->create(), '2026-09-10');
    $prune = app(PruneAppPageViews::class);

    $prune->handle(CarbonImmutable::parse('2026-12-15'));
    $prune->handle(CarbonImmutable::parse('2026-12-16'));

    expect(DB::table('app_daily_analytics')->sole()->visits)->toBe(1);
});

it('runs every night', function (): void {
    $this->artisan('schedule:list')->expectsOutputToContain('promobuilder:prune-app-page-views');
});
