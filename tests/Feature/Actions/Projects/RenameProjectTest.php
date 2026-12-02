<?php

declare(strict_types=1);

use App\Actions\Projects\RenameProject;
use App\Models\Project;

it('renames the project and keeps its address', function (): void {
    $project = Project::factory()->create(['name' => 'Controle de trocas de produtos', 'slug' => 'controle-de-trocas']);

    app(RenameProject::class)->handle($project, 'Trocas nas lojas');

    expect($project->refresh()->name)->toBe('Trocas nas lojas')
        ->and($project->slug)->toBe('controle-de-trocas');
});
