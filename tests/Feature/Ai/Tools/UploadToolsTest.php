<?php

declare(strict_types=1);

use App\Ai\Tools\ReadUpload;
use App\Ai\Tools\SearchUploads;
use App\Models\Project;
use App\Models\ProjectFile;
use Laravel\Ai\Tools\Request;

function projectWithDeck(): Project
{
    $project = Project::factory()->create();
    ProjectFile::factory()->for($project)->create([
        'name' => 'Proposta.pptx',
        'content' => "## Slide 1\n\nObjetivo: controlar trocas\n\n## Slide 2\n\nPrazo de troca: 30 dias",
    ]);

    return $project;
}

it('reads the whole text of an uploaded file, or one section of it', function (): void {
    $tool = new ReadUpload(projectWithDeck());

    expect($tool->handle(new Request(['name' => 'proposta.pptx'])))->toContain('## Slide 1')->toContain('## Slide 2')
        ->and($tool->handle(new Request(['name' => 'Proposta.pptx', 'section' => 'Slide 2'])))->toBe("## Slide 2\n\nPrazo de troca: 30 dias")
        ->and($tool->handle(new Request(['name' => 'Proposta.pptx', 'section' => 'Slide 9'])))->toStartWith('Error: Proposta.pptx has no section');
});

it('tells the agent when a file was removed, is still being read, is unreadable or is an image', function (): void {
    $project = Project::factory()->create();
    ProjectFile::factory()->for($project)->processing()->create(['name' => 'novo.pdf']);
    ProjectFile::factory()->for($project)->failed()->create(['name' => 'quebrado.docx', 'error' => 'zip inválido']);
    ProjectFile::factory()->for($project)->image()->create(['name' => 'tela.png', 'summary' => 'Imagem · 40×20']);
    $tool = new ReadUpload($project);

    expect($tool->handle(new Request(['name' => 'sumiu.pdf'])))->toContain('it was removed, or never uploaded')
        ->and($tool->handle(new Request(['name' => 'novo.pdf'])))->toContain('still being read')
        ->and($tool->handle(new Request(['name' => 'quebrado.docx'])))->toContain('zip inválido')
        ->and($tool->handle(new Request(['name' => 'tela.png'])))->toContain('is an image');
});

it('does not read the files of another project', function (): void {
    projectWithDeck();

    expect((new ReadUpload(Project::factory()->create()))->handle(new Request(['name' => 'Proposta.pptx'])))->toStartWith('Error:');
});

it('finds the lines that mention a word, with their file and section', function (): void {
    $result = (new SearchUploads(projectWithDeck()))->handle(new Request(['query' => 'PRAZO']));

    expect($result)->toBe('Proposta.pptx > Slide 2: Prazo de troca: 30 dias');
});

it('says when nothing matches and refuses a one-letter search', function (): void {
    $tool = new SearchUploads(projectWithDeck());

    expect($tool->handle(new Request(['query' => 'devolução'])))->toBe('No uploaded file mentions "devolução".')
        ->and($tool->handle(new Request(['query' => 'a'])))->toStartWith('Error:');
});
