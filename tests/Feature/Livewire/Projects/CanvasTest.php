<?php

declare(strict_types=1);

use App\Enums\BuildStatus;
use App\Livewire\Projects\Canvas;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Version;
use Livewire\Livewire;

it('knows the preview has nothing to show until the project has its first build', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->pendingBuild()->create();
    $project->update(['current_version_id' => $version->id]);

    $canvas = Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project]);

    expect($canvas->instance()->hasBuiltPreview)->toBeFalse();

    $version->update(['build_status' => BuildStatus::Succeeded]);

    expect(Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project])->instance()->hasBuiltPreview)->toBeTrue();
});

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

it('offers the app data tab only to people who may see the data of some environment', function (): void {
    $project = Project::factory()->create();
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($project->owner)->test(Canvas::class, ['project' => $project])
        ->assertSeeHtml('aria-label="Banco"');

    Livewire::actingAs($viewer)->test(Canvas::class, ['project' => $project])
        ->assertDontSeeHtml('aria-label="Banco"');
});
