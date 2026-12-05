<?php

declare(strict_types=1);

use App\Actions\AppData\SetAppDatabaseLimit;
use App\Enums\AppEnvironment;
use App\Models\AppDataAudit;
use App\Models\User;
use App\Services\AppData\AppDatabase;

usesTemporaryAppDatabases();

beforeEach(function (): void {
    $this->project = projectWithTasks();
});

it('lets an admin raise the production size cap of one project', function (): void {
    $admin = User::factory()->admin()->create();

    app(SetAppDatabaseLimit::class)->handle($this->project, $admin, 2048);

    expect(app(AppDatabase::class)->maxMegabytes($this->project->refresh(), AppEnvironment::Production))->toBe(2048)
        ->and(app(AppDatabase::class)->maxMegabytes($this->project, AppEnvironment::Preview))->toBe((int) config('promobuilder.app_databases.max_megabytes.preview'))
        ->and(AppDataAudit::query()->sole()->after)->toBe(['max_mb' => 2048]);

    app(SetAppDatabaseLimit::class)->handle($this->project, $admin, null);
    expect(app(AppDatabase::class)->maxMegabytes($this->project->refresh(), AppEnvironment::Production))->toBe((int) config('promobuilder.app_databases.max_megabytes.production'));
});
