<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\ProjectFile;
use App\Queries\Files\SearchProjectFilesQuery;

it('finds the ready files of the project whose text has the term', function (): void {
    $project = Project::factory()->create();
    $match = ProjectFile::factory()->for($project)->create(['name' => 'regras.pdf', 'content' => 'A troca vale por 30 dias.']);
    ProjectFile::factory()->for($project)->create(['name' => 'outro.pdf', 'content' => 'Nada aqui.']);
    ProjectFile::factory()->for($project)->processing()->create(['name' => 'novo.pdf', 'content' => 'Troca em processamento.']);
    ProjectFile::factory()->create(['content' => 'troca de outro projeto']);

    expect(app(SearchProjectFilesQuery::class)->handle($project, 'TROCA')->pluck('id')->all())->toBe([$match->id]);
});
