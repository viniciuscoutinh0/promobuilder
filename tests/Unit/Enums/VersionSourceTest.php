<?php

declare(strict_types=1);

use App\Enums\VersionSource;

it('puts every version source in exactly one class: the agent, a person, or the template', function (VersionSource $source): void {
    $classes = array_filter([$source->isByAgent(), $source->isHandEdit(), $source === VersionSource::Template]);

    expect($classes)->toHaveCount(1);
})->with(VersionSource::cases());

it('counts as hand edits what a person changed', function (VersionSource $source, bool $byAgent, bool $handEdit): void {
    expect($source->isByAgent())->toBe($byAgent)
        ->and($source->isHandEdit())->toBe($handEdit);
})->with([
    'template' => [VersionSource::Template, false, false],
    'chat' => [VersionSource::Chat, true, false],
    'autofix' => [VersionSource::Autofix, true, false],
    'manual' => [VersionSource::Manual, false, true],
    'visual' => [VersionSource::Visual, false, true],
    'restore' => [VersionSource::Restore, false, true],
    'spec approval' => [VersionSource::Spec, false, true],
]);
