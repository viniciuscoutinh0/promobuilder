<?php

declare(strict_types=1);

use App\Ai\Tools\SearchUploads;
use App\Models\Project;
use App\Models\ProjectFile;
use Laravel\Ai\Tools\Request;

function projectWithDeckToSearch(): Project
{
    $project = Project::factory()->create();
    ProjectFile::factory()->for($project)->create([
        'name' => 'Proposta.pptx',
        'content' => "## Slide 1\n\nObjetivo: controlar trocas\n\n## Slide 2\n\nPrazo de troca: 30 dias",
    ]);

    return $project;
}

it('finds the lines that mention a word, with their file and section', function (): void {
    $result = (new SearchUploads(projectWithDeckToSearch()))->handle(new Request(['query' => 'PRAZO']));

    expect($result)->toBe('Proposta.pptx > Slide 2: Prazo de troca: 30 dias');
});

it('says when nothing matches and refuses a one-letter search', function (): void {
    $tool = new SearchUploads(projectWithDeckToSearch());

    expect($tool->handle(new Request(['query' => 'devolução'])))->toBe('No uploaded file mentions "devolução".')
        ->and($tool->handle(new Request(['query' => 'a'])))->toStartWith('Error:');
});
