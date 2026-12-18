<?php

declare(strict_types=1);

use App\Actions\Auth\EndHostSession;
use App\Actions\Auth\ResolveServedBuild;
use App\Enums\HostKind;
use App\Exceptions\Auth\HostSessionInvalid;
use App\Models\Project;
use App\Models\Version;

it('ends the session at once, even for a file whose check was just remembered', function (): void {
    $project = Project::factory()->create();
    Version::factory()->for($project)->create(['number' => 1]);
    $token = previewToken($project);
    expect(app(ResolveServedBuild::class)->handle(HostKind::Preview, $project, $token))->toBe(1);

    app(EndHostSession::class)->handle(HostKind::Preview, $project, $token);

    expect(fn () => app(ResolveServedBuild::class)->handle(HostKind::Preview, $project, $token))->toThrow(HostSessionInvalid::class);
});

it('leaves the other sessions of the project alone', function (): void {
    $project = Project::factory()->create();
    Version::factory()->for($project)->create(['number' => 1]);
    $other = previewToken($project);

    app(EndHostSession::class)->handle(HostKind::Preview, $project, previewToken($project));

    expect(app(ResolveServedBuild::class)->handle(HostKind::Preview, $project, $other))->toBe(1);
});
