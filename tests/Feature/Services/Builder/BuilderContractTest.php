<?php

declare(strict_types=1);

use App\Ai\Tools\CopyUploadToApp;
use App\Data\Builder\BuildResultData;
use App\Data\Builder\CheckResultData;
use App\Data\Visual\VisualElementData;
use App\Data\Visual\VisualTargetData;
use App\Enums\BuildFailure;
use App\Enums\ProjectKind;
use App\Enums\VisualRefusal;
use App\Jobs\BuildVersionJob;
use App\Models\Project;
use App\Services\Builder\BuilderContract;

// The platform's half of the contract with the builder: .docker/builder/contract.test.mjs checks
// that the builder answers like contract-fixtures.json, and this file feeds the same answers to
// the platform's DTOs and enums.

/**
 * @return array<string, mixed>
 */
function builderFixtures(): array
{
    return json_decode((string) file_get_contents(base_path('.docker/builder/contract-fixtures.json')), true, flags: JSON_THROW_ON_ERROR);
}

it('knows exactly the build failures and visual refusals the builder can report', function (): void {
    expect(array_column(BuildFailure::cases(), 'value'))->toBe(BuilderContract::buildFailures())
        ->and(array_column(VisualRefusal::cases(), 'value'))->toBe(BuilderContract::visualRefusals());
});

it('knows exactly the project kinds the builder builds', function (): void {
    expect(array_column(ProjectKind::cases(), 'value'))->toBe(BuilderContract::projectKinds());
});

it('lists in every other template only packages the app template installs, at the same version', function (ProjectKind $kind): void {
    // The builder image installs only the app template's node_modules and builds every kind with it.
    $manifest = fn (ProjectKind $of): array => json_decode((string) file_get_contents($of->templatePath().'/package.json'), true, flags: JSON_THROW_ON_ERROR);
    $installed = [...$manifest(ProjectKind::App)['dependencies'], ...$manifest(ProjectKind::App)['devDependencies']];
    $listed = [...$manifest($kind)['dependencies'] ?? [], ...$manifest($kind)['devDependencies'] ?? []];

    expect(array_diff_assoc($listed, $installed))->toBe([]);
})->with(array_values(array_filter(ProjectKind::cases(), fn (ProjectKind $kind): bool => $kind !== ProjectKind::App)));

it('starts every project of a kind with the files the builder replaces in it', function (): void {
    foreach (BuilderContract::kindPlatformFiles() as $kind => $files) {
        $kind = ProjectKind::from($kind);
        foreach ($files as $file) {
            $shared = in_array($file, $kind->sharedTemplateFiles(), true) && file_exists(ProjectKind::sharedTemplatePath().'/'.$file);
            expect($shared || file_exists($kind->templatePath().'/'.$file))->toBeTrue("{$kind->value}: {$file}");
        }
    }
});

it('reads every build answer of the builder', function (string $name, bool $succeeded, ?BuildFailure $failure): void {
    $result = BuildResultData::fromResponse(builderFixtures()['build'][$name]);

    expect($result->succeeded)->toBe($succeeded)
        ->and($result->failure)->toBe($failure)
        ->and($result->log)->not->toBe('');
})->with([
    ['succeeded', true, null],
    ['typecheck', false, BuildFailure::TypeCheck],
    ['packages', false, BuildFailure::Packages],
    ['timeout', false, BuildFailure::Timeout],
    ['internal', false, BuildFailure::Internal],
]);

it('reads the app files of a build', function (): void {
    $result = BuildResultData::fromResponse(builderFixtures()['build']['succeeded']);

    expect($result->appConfig)->toBe('{"tables":{}}')
        ->and($result->migrations)->toBe(['001_create_tasks.sql' => 'CREATE TABLE tasks (id INTEGER PRIMARY KEY);'])
        ->and($result->queries)->toBe([])
        ->and($result->emails)->toHaveKeys(['pedido.html', 'pedido.json']);
});

it('reads the steps of a check', function (): void {
    $result = CheckResultData::fromResponse(builderFixtures()['check']);

    expect($result->passed)->toBeFalse()
        ->and(array_map(fn ($step): array => [$step->name, $step->passed], $result->steps))
        ->toBe([['typecheck', true], ['tests', false], ['lint', true]]);
});

it('reads an inspected element and a refusal', function (): void {
    $visual = builderFixtures()['visual'];
    $element = VisualElementData::fromResponse(VisualTargetData::fromSrc("src/App.tsx:{$visual['line']}:{$visual['column']}", ProjectKind::App), $visual['inspect']['element']);

    expect([$element->tag, $element->text, $element->classEditable, $element->className])->toBe(['h1', 'Pedidos', true, 'text-2xl'])
        ->and($element->snippet)->toBe($visual['inspect']['element']['snippet'])
        ->and(VisualRefusal::tryFrom($visual['refusal']['reason']))->toBe(VisualRefusal::NotFound);
});

it('routes public ids of the format the builder accepts', function (): void {
    $project = Project::factory()->create();

    expect(preg_match('/^'.BuilderContract::publicIdPattern().'$/', $project->public_id))->toBe(1);
});

it('lets the agent write only database files the builder reads', function (): void {
    expect(BuilderContract::maxSourceBytes())->toBeLessThanOrEqual(BuilderContract::maxDbFileBytes());
});

it('keeps uploads and database files the platform writes out of what the checker gets, so their size never fails the checks', function (): void {
    expect(BuilderContract::checkerSkippedDirs())
        ->toContain(CopyUploadToApp::TARGET_DIRECTORY)
        ->toContain(strtok(BuilderContract::migrationsDirectory(), '/'));
});

it('gives up on the builder only after the builder reports its own timeout', function (): void {
    expect((new BuildVersionJob(1))->timeout)->toBeGreaterThan(config('services.builder.timeout'))
        ->and(config('services.builder.timeout'))->toBeGreaterThan(BuilderContract::buildSeconds())
        ->and(config('services.builder.check_timeout'))->toBeGreaterThan(BuilderContract::checkSeconds())
        ->and(BuilderContract::checkSeconds())->toBeGreaterThan(BuilderContract::checkerSeconds());
});
