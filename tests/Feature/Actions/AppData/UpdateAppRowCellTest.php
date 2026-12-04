<?php

declare(strict_types=1);

use App\Actions\AppData\UpdateAppRowCell;
use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Exceptions\AppData\ColumnsNotEditable;
use App\Exceptions\Apps\AppRowRejected;
use App\Models\AppDataAudit;

usesTemporaryAppDatabases();

beforeEach(function (): void {
    $this->project = projectWithTasks();
});

it('edits any user\'s row and audits production changes with the old and new values', function (): void {
    app(UpdateAppRowCell::class)->handle($this->project, AppEnvironment::Production, 'tasks', $this->project->owner, 1, 'title', 'Corrigido');

    $audit = AppDataAudit::query()->sole();
    expect(tasksRow($this->project, AppEnvironment::Production, 1)['title'])->toBe('Corrigido')
        ->and($audit->action)->toBe(AppDataAuditAction::Update)
        ->and($audit->user_id)->toBe($this->project->owner_id)
        ->and($audit->table_name)->toBe('tasks')
        ->and($audit->row_id)->toBe(1)
        ->and($audit->before['title'])->toBe('De outro usuário')
        ->and($audit->after['title'])->toBe('Corrigido');
});

it('treats an empty value as NULL and reports values the column refuses', function (): void {
    app(UpdateAppRowCell::class)->handle($this->project, AppEnvironment::Preview, 'tasks', $this->project->owner, 1, 'points', '');
    expect(tasksRow($this->project, AppEnvironment::Preview, 1)['points'])->toBeNull();

    expect(fn () => app(UpdateAppRowCell::class)->handle($this->project, AppEnvironment::Preview, 'tasks', $this->project->owner, 1, 'points', 'muitos'))
        ->toThrow(AppRowRejected::class);
});

it('never edits the platform columns or unknown columns', function (string $column): void {
    expect(fn () => app(UpdateAppRowCell::class)->handle($this->project, AppEnvironment::Preview, 'tasks', $this->project->owner, 1, $column, '5'))
        ->toThrow(ColumnsNotEditable::class);
})->with(['id', 'owner_id', 'created_at', 'nada']);
