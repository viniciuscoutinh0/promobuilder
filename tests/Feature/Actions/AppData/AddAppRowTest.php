<?php

declare(strict_types=1);

use App\Actions\AppData\AddAppRow;
use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Models\AppDataAudit;

usesTemporaryAppDatabases();

beforeEach(function (): void {
    $this->project = projectWithTasks();
});

it('adds a row owned by the editor, with the platform columns filled', function (): void {
    $row = app(AddAppRow::class)->handle($this->project, AppEnvironment::Preview, 'tasks', $this->project->owner, ['title' => 'Nova', 'points' => '3']);

    expect($row['title'])->toBe('Nova')
        ->and($row['points'])->toBe(3)
        ->and($row['owner_id'])->toBe($this->project->owner_id)
        ->and($row['created_at'])->not->toBeNull()
        ->and(AppDataAudit::query()->count())->toBe(0);
});

it('audits a row added in production', function (): void {
    $row = app(AddAppRow::class)->handle($this->project, AppEnvironment::Production, 'tasks', $this->project->owner, ['title' => 'Nova']);

    expect(AppDataAudit::query()->sole())
        ->action->toBe(AppDataAuditAction::Insert)
        ->row_id->toBe($row['id']);
});
