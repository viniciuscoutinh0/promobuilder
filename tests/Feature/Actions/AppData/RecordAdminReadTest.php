<?php

declare(strict_types=1);

use App\Actions\AppData\RecordAdminRead;
use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Models\AppDataAudit;
use App\Models\Project;
use App\Models\User;

it('records an admin who is not the owner reading production', function (): void {
    $project = Project::factory()->create();
    $admin = User::factory()->admin()->create();

    app(RecordAdminRead::class)->handle($project, $admin, AppEnvironment::Production, AppDataAuditAction::Export, 'tasks');

    expect(AppDataAudit::query()->sole())->action->toBe(AppDataAuditAction::Export)->user_id->toBe($admin->id);
});

it('records nothing for the owner or outside production', function (): void {
    $project = Project::factory()->create();
    $project->owner->update(['is_admin' => true]);
    $admin = User::factory()->admin()->create();

    app(RecordAdminRead::class)->handle($project, $project->owner, AppEnvironment::Production, AppDataAuditAction::Download);
    app(RecordAdminRead::class)->handle($project, $admin, AppEnvironment::Preview, AppDataAuditAction::Download);

    expect(AppDataAudit::query()->count())->toBe(0);
});

it('records views at most once every 10 minutes per table, other reads every time', function (): void {
    $project = Project::factory()->create();
    $admin = User::factory()->admin()->create();
    $record = fn (AppDataAuditAction $action, string $table = 'tasks') => app(RecordAdminRead::class)->handle($project, $admin, AppEnvironment::Production, $action, $table);

    $record(AppDataAuditAction::View);
    $record(AppDataAuditAction::View);
    $record(AppDataAuditAction::View, 'products');
    $record(AppDataAuditAction::Export);
    $record(AppDataAuditAction::Export);
    expect(AppDataAudit::query()->count())->toBe(4);

    $this->travel(11)->minutes();
    $record(AppDataAuditAction::View);
    expect(AppDataAudit::query()->count())->toBe(5);
});
