<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\ProjectFile;
use App\Queries\Files\ProjectFilesQuery;

it('lists the files of the project, newest first', function (): void {
    $project = Project::factory()->create();
    $older = ProjectFile::factory()->for($project)->create(['created_at' => now()->subDay()]);
    $newer = ProjectFile::factory()->for($project)->create(['created_at' => now()]);
    ProjectFile::factory()->create();

    expect(app(ProjectFilesQuery::class)->handle($project)->pluck('id')->all())->toBe([$newer->id, $older->id]);
});
