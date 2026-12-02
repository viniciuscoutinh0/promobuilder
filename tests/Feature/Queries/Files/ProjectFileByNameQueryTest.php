<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\ProjectFile;
use App\Queries\Files\ProjectFileByNameQuery;

it('finds a file of the project by name, ignoring case', function (): void {
    $project = Project::factory()->create();
    $file = ProjectFile::factory()->for($project)->create(['name' => 'Briefing.docx']);
    ProjectFile::factory()->create(['name' => 'Outro.docx']);

    expect(app(ProjectFileByNameQuery::class)->handle($project, ' briefing.DOCX ')?->is($file))->toBeTrue()
        ->and(app(ProjectFileByNameQuery::class)->handle($project, 'Outro.docx'))->toBeNull();
});
