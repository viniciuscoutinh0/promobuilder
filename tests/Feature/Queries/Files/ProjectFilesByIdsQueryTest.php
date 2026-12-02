<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\ProjectFile;
use App\Queries\Files\ProjectFilesByIdsQuery;

it('finds the files of the project among the ids, keyed by id', function (): void {
    $project = Project::factory()->create();
    $mine = ProjectFile::factory()->for($project)->create();
    $other = ProjectFile::factory()->create();

    $files = app(ProjectFilesByIdsQuery::class)->handle($project, [$mine->id, $other->id, 999]);

    expect($files->keys()->all())->toBe([$mine->id]);
});

it('finds nothing for no ids', function (): void {
    expect(app(ProjectFilesByIdsQuery::class)->handle(Project::factory()->create(), []))->toBeEmpty();
});
