<?php

declare(strict_types=1);

use App\Actions\Projects\Data\AddProjectDataSource;
use App\Enums\SourceAccess;
use App\Exceptions\HouseData\DataSourceAccessMismatch;
use App\Exceptions\HouseData\DataSourceUnavailable;
use App\Models\Dataset;
use App\Models\Project;
use App\Models\ProjectDataSource;

it('adds a free source to the project once', function (): void {
    $project = Project::factory()->create();
    $free = Dataset::factory()->access(SourceAccess::Free)->create();

    app(AddProjectDataSource::class)->handle($project, $free);
    app(AddProjectDataSource::class)->handle($project, $free);

    expect(ProjectDataSource::query()->sole())
        ->project_id->toBe($project->id)
        ->grantable_id->toBe($free->id);
});

it('refuses a source that is not free', function (SourceAccess $access): void {
    expect(fn () => app(AddProjectDataSource::class)->handle(Project::factory()->create(), Dataset::factory()->access($access)->create()))
        ->toThrow(DataSourceAccessMismatch::class);
})->with([SourceAccess::Approval, SourceAccess::Open]);

it('refuses an inactive source', function (): void {
    $inactive = Dataset::factory()->access(SourceAccess::Free)->create(['is_active' => false]);

    expect(fn () => app(AddProjectDataSource::class)->handle(Project::factory()->create(), $inactive))
        ->toThrow(DataSourceUnavailable::class);
});

it('refuses a source removed in the meantime', function (): void {
    $free = Dataset::factory()->access(SourceAccess::Free)->create();
    $loaded = Dataset::query()->find($free->id);
    $free->delete();

    expect(fn () => app(AddProjectDataSource::class)->handle(Project::factory()->create(), $loaded))
        ->toThrow(DataSourceUnavailable::class);
});
