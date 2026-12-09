<?php

declare(strict_types=1);

use App\Enums\BuildStatus;
use App\Enums\ProjectSection;
use App\Livewire\Projects\Canvas;
use App\Livewire\Projects\DataAccess;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Version;
use Livewire\Livewire;

it('says a new preview is being generated only while a build runs', function (): void {
    $project = Project::factory()->create();
    Version::factory()->for($project)->create();
    $building = Version::factory()->for($project)->pendingBuild()->create();
    $project->update(['current_version_id' => $building->id]);

    Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project])
        ->assertSeeHtml('aria-label="Gerando o preview"');

    $building->update(['build_status' => BuildStatus::Succeeded]);

    Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project])
        ->assertDontSeeHtml('aria-label="Gerando o preview"');
});

it('lists the app database in Mais only to people who may see the data of some environment', function (): void {
    $project = Project::factory()->create();
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project])
        ->assertSeeHtml('data-section="'.ProjectSection::Database->value.'"');

    Livewire::actingAs($viewer)->test(Canvas::class, ['project' => $project])
        ->assertDontSeeHtml('data-section="'.ProjectSection::Database->value.'"')
        ->assertSeeHtml('data-section="'.ProjectSection::Skills->value.'"')
        ->assertSeeHtml('data-section="'.ProjectSection::CompanyData->value.'"');
});

it('keeps Preview, Código and Arquivos on top and the rest behind Mais', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project])
        ->assertSeeHtml('aria-label="Preview"')
        ->assertSeeHtml('aria-label="Código"')
        ->assertSeeHtml('aria-label="Arquivos"')
        ->assertSeeHtml('aria-label="Mais"')
        ->assertDontSeeHtml('aria-label="Habilidades"')
        ->assertDontSeeHtml('aria-label="Banco"')
        ->assertSeeLivewire(DataAccess::class);
});

it('tells the person watching when a build of the project ends, and reloads the preview only when it worked', function (string $status, string $variant, string $text, bool $reloads): void {
    $project = Project::factory()->create();

    $component = Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project])
        ->call('onVersionUpdated', ['version_id' => 1, 'number' => 3, 'build_status' => $status])
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['dataset']['variant'] === $variant
            && str_contains($params['slots']['text'], $text));

    $reloads ? $component->assertDispatched('preview-reload') : $component->assertNotDispatched('preview-reload');
})->with([
    'succeeded' => [BuildStatus::Succeeded->value, 'success', 'Versão 3 pronta', true],
    'failed' => [BuildStatus::Failed->value, 'danger', 'build da versão 3 falhou', false],
]);

it('says nothing while a build has not ended', function (): void {
    $project = Project::factory()->create();

    Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project])
        ->call('onVersionUpdated', ['version_id' => 1, 'number' => 3, 'build_status' => BuildStatus::Building->value])
        ->assertNotDispatched('toast-show');
});

it('leaves emails and app roles out of a presentation', function (): void {
    $app = Project::factory()->create();
    $deck = Project::factory()->deck()->create();

    Livewire::actingAs($app->owner)->test(Canvas::class, ['project' => $app])
        ->assertSeeHtml('data-section="'.ProjectSection::Emails->value.'"')
        ->assertSeeHtml('data-section="'.ProjectSection::Roles->value.'"');

    Livewire::actingAs($deck->owner)->test(Canvas::class, ['project' => $deck])
        ->assertDontSeeHtml('data-section="'.ProjectSection::Emails->value.'"')
        ->assertDontSeeHtml('data-section="'.ProjectSection::Roles->value.'"')
        ->assertSeeHtml('data-section="'.ProjectSection::CompanyData->value.'"');
});
