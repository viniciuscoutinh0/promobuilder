<?php

declare(strict_types=1);

use App\Enums\VersionSource;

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
