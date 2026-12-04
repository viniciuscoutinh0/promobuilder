<?php

declare(strict_types=1);

use App\Actions\AppData\AddAppRow;
use App\Actions\AppData\DeleteAppRows;
use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Models\AppDataAudit;

usesTemporaryAppDatabases();

beforeEach(function (): void {
    $this->project = projectWithTasks();
});

it('deletes rows and audits each one in production', function (): void {
    app(AddAppRow::class)->handle($this->project, AppEnvironment::Production, 'tasks', $this->project->owner, ['title' => 'Outra']);

    app(DeleteAppRows::class)->handle($this->project, AppEnvironment::Production, 'tasks', $this->project->owner, [1, 2, 999]);

    expect(tasksRow($this->project, AppEnvironment::Production, 1))->toBeFalse()
        ->and(AppDataAudit::query()->where('action', AppDataAuditAction::Delete->value)->pluck('row_id')->all())->toBe([1, 2])
        ->and(AppDataAudit::query()->where('action', AppDataAuditAction::Insert->value)->count())->toBe(1);
});
