<?php

declare(strict_types=1);

use App\Actions\AppData\AuditProductionWrite;
use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Models\AppDataAudit;
use App\Models\Project;

function auditedWrite(AppEnvironment $environment, callable $write, callable $outcome): mixed
{
    $project = Project::factory()->create();

    return app(AuditProductionWrite::class)->handle($project, $project->owner, $environment, AppDataAuditAction::Update, 'tasks', 7, ['title' => 'a'], $write, $outcome);
}

it('records a production write with what it produced', function (): void {
    $result = auditedWrite(AppEnvironment::Production, fn (): string => 'feito', fn (string $result): array => ['after' => ['title' => $result]]);

    expect($result)->toBe('feito')
        ->and(AppDataAudit::query()->sole())
        ->row_id->toBe(7)
        ->before->toBe(['title' => 'a'])
        ->after->toBe(['title' => 'feito']);
});

it('keeps no audit when the write changed nothing', function (): void {
    expect(auditedWrite(AppEnvironment::Production, fn (): bool => false, fn (bool $removed): ?array => $removed ? [] : null))->toBeFalse()
        ->and(AppDataAudit::query()->count())->toBe(0);
});

it('keeps no audit when the write fails', function (): void {
    expect(fn () => auditedWrite(AppEnvironment::Production, fn () => throw new RuntimeException('falhou'), fn (): array => []))
        ->toThrow(RuntimeException::class, 'falhou');

    expect(AppDataAudit::query()->count())->toBe(0);
});

it('does not audit writes outside production', function (): void {
    expect(auditedWrite(AppEnvironment::Preview, fn (): string => 'ok', fn (): array => []))->toBe('ok')
        ->and(AppDataAudit::query()->count())->toBe(0);
});
