<?php

declare(strict_types=1);

use App\Actions\Auth\ExchangeHostCode;
use App\Actions\Auth\IssueHostCode;
use App\Enums\HostKind;
use App\Exceptions\Auth\HostSessionInvalid;
use App\Models\Project;

function hostCode(HostKind $host, Project $project): string
{
    return app(IssueHostCode::class)->handle($host, $project, $project->owner);
}

it('turns a code into a session once', function (HostKind $host): void {
    $project = Project::factory()->create();
    $code = hostCode($host, $project);

    $session = app(ExchangeHostCode::class)->handle($host, $project, $code);

    expect($session->token)->not->toBe('')
        ->and($session->path)->toBe('/')
        ->and(fn () => app(ExchangeHostCode::class)->handle($host, $project, $code))->toThrow(HostSessionInvalid::class);
})->with(HostKind::cases());

it('rejects a code issued for another project', function (): void {
    $code = hostCode(HostKind::Preview, Project::factory()->create());

    expect(fn () => app(ExchangeHostCode::class)->handle(HostKind::Preview, Project::factory()->create(), $code))
        ->toThrow(HostSessionInvalid::class);
});

it('rejects a code issued for the other kind of host', function (): void {
    $project = Project::factory()->create();

    expect(fn () => app(ExchangeHostCode::class)->handle(HostKind::App, $project, hostCode(HostKind::Preview, $project)))
        ->toThrow(HostSessionInvalid::class)
        ->and(fn () => app(ExchangeHostCode::class)->handle(HostKind::Preview, $project, hostCode(HostKind::App, $project)))
        ->toThrow(HostSessionInvalid::class);
});

it('rejects an expired code', function (): void {
    $project = Project::factory()->create();
    $code = hostCode(HostKind::Preview, $project);

    $this->travel(2)->minutes();

    expect(fn () => app(ExchangeHostCode::class)->handle(HostKind::Preview, $project, $code))->toThrow(HostSessionInvalid::class);
});
