<?php

declare(strict_types=1);

use App\Actions\Auth\ExchangeHostCode;
use App\Actions\Auth\IssueHostCode;
use App\Enums\HostKind;
use App\Models\Project;

it('keeps the page to open after sign-in', function (): void {
    $project = Project::factory()->create();
    $code = app(IssueHostCode::class)->handle(HostKind::App, $project, $project->owner, '/pedidos?loja=3');

    expect(app(ExchangeHostCode::class)->handle(HostKind::App, $project, $code)->path)->toBe('/pedidos?loja=3');
});

it('only returns to paths on the host itself', function (string $path): void {
    $project = Project::factory()->create();
    $code = app(IssueHostCode::class)->handle(HostKind::App, $project, $project->owner, $path);

    expect(app(ExchangeHostCode::class)->handle(HostKind::App, $project, $code)->path)->toBe('/');
})->with(['//evil.example', '/\\evil.example', 'https://evil.example/', 'pedidos', "/\npedidos"]);
