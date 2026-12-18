<?php

declare(strict_types=1);

use App\Data\Analytics\AppAnalyticsData;
use App\Models\AppPageView;
use App\Models\Project;
use App\Models\User;
use App\Queries\Analytics\AppAnalyticsQuery;
use Carbon\CarbonImmutable;

const TODAY = '2026-12-15';

function pageView(Project $project, User $user, string $day, string $path = '/', bool $startsVisit = true): void
{
    AppPageView::query()->create([
        'project_id' => $project->id,
        'user_id' => $user->id,
        'department' => $user->department,
        'path' => $path,
        'day' => $day,
        'starts_visit' => $startsVisit,
        'viewed_at' => $day.' 12:00:00',
    ]);
}

function analytics(Project $project, int $days = 7, ?string $department = null): AppAnalyticsData
{
    return app(AppAnalyticsQuery::class)->handle($project, $days, $department, CarbonImmutable::parse(TODAY));
}

it('counts visits, people and page views per day, with every day of the period', function (): void {
    $project = Project::factory()->create();
    [$ana, $bia] = User::factory()->count(2)->create();
    pageView($project, $ana, '2026-12-15', '/');
    pageView($project, $ana, '2026-12-15', '/pedidos', startsVisit: false);
    pageView($project, $bia, '2026-12-15', '/');
    pageView($project, $ana, '2026-12-13', '/');
    pageView($project, $ana, '2026-12-08', '/'); // outside the last 7 days
    pageView(Project::factory()->create(), $ana, '2026-12-15', '/');

    $data = analytics($project);

    expect($data->visits)->toBe(3)
        ->and($data->people)->toBe(2)
        ->and($data->pageViews)->toBe(4)
        ->and(array_column($data->days, 'date'))->toBe(['2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13', '2026-12-14', '2026-12-15'])
        ->and($data->days[6])->toBe(['date' => '2026-12-15', 'visits' => 2, 'people' => 2, 'page_views' => 3])
        ->and($data->days[4])->toBe(['date' => '2026-12-13', 'visits' => 1, 'people' => 1, 'page_views' => 1])
        ->and($data->days[0])->toBe(['date' => '2026-12-09', 'visits' => 0, 'people' => 0, 'page_views' => 0]);
});

it('ranks the ten most viewed pages', function (): void {
    $project = Project::factory()->create();
    $user = User::factory()->create();
    foreach (range(1, 12) as $n) {
        foreach (range(1, $n) as $ignored) {
            pageView($project, $user, TODAY, "/p{$n}");
        }
    }

    $pages = analytics($project)->pages;

    expect($pages)->toHaveCount(10)
        ->and($pages[0])->toBe(['path' => '/p12', 'views' => 12])
        ->and($pages[9])->toBe(['path' => '/p3', 'views' => 3]);
});

it('gives a department its own tab only with three people, and gathers the rest in Outros', function (): void {
    $project = Project::factory()->create();
    $people = fn (int $count, ?string $department) => User::factory()->count($count)->create(['department' => $department]);
    foreach ($people(3, 'Comercial') as $user) {
        pageView($project, $user, TODAY);
    }
    foreach ($people(2, 'Jurídico') as $user) {
        pageView($project, $user, TODAY);
    }
    pageView($project, $people(1, null)->first(), TODAY);

    $data = analytics($project);

    expect($data->departments)->toBe([['name' => 'Comercial', 'visits' => 3], ['name' => AppAnalyticsQuery::OTHERS, 'visits' => 3]]);

    $others = analytics($project, department: AppAnalyticsQuery::OTHERS);
    expect($others->visits)->toBe(3)->and($others->people)->toBe(3)
        ->and(analytics($project, department: 'Comercial')->people)->toBe(3);
});

it('hides Outros below three people and shows at most five departments', function (): void {
    $project = Project::factory()->create();
    foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $index => $department) {
        foreach (User::factory()->count(3)->create(['department' => $department]) as $user) {
            foreach (range(0, $index) as $ignored) {
                pageView($project, $user, TODAY);
            }
        }
    }

    expect(array_column(analytics($project)->departments, 'name'))->toBe(['F', 'E', 'D', 'C', 'B', AppAnalyticsQuery::OTHERS]);

    $small = Project::factory()->create();
    foreach (User::factory()->count(2)->create(['department' => 'X']) as $user) {
        pageView($small, $user, TODAY);
    }
    expect(analytics($small)->departments)->toBe([])
        ->and(analytics($small)->visits)->toBe(2);
});

it('falls back to every visit for a department that is not a tab', function (): void {
    $project = Project::factory()->create();
    foreach (User::factory()->count(2)->create(['department' => 'Jurídico']) as $user) {
        pageView($project, $user, TODAY);
    }

    $data = analytics($project, department: 'Jurídico');

    expect($data->department)->toBeNull()->and($data->visits)->toBe(2);
});

it('counts anonymous visitors apart from people and keeps them out of every department tab', function (): void {
    $project = Project::factory()->create();
    $people = User::factory()->count(3)->create(['department' => null]);
    foreach ($people as $user) {
        pageView($project, $user, '2026-12-15');
    }
    foreach (['a', 'a', 'b'] as $i => $visitor) {
        AppPageView::query()->create([
            'project_id' => $project->id, 'user_id' => null, 'visitor' => $visitor, 'department' => null,
            'path' => '/', 'day' => '2026-12-15', 'starts_visit' => $i !== 1, 'viewed_at' => '2026-12-15 12:00:00',
        ]);
    }

    $all = analytics($project);
    $others = analytics($project, department: AppAnalyticsQuery::OTHERS);

    expect($all)->visits->toBe(5)->people->toBe(3)->anonymous->toBe(2)->pageViews->toBe(6)
        ->and($others)->visits->toBe(3)->people->toBe(3)->anonymous->toBe(0);
});
