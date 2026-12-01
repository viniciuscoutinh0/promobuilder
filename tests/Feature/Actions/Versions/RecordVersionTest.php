<?php

declare(strict_types=1);

use App\Actions\Versions\RecordVersion;
use App\Enums\BuildStatus;
use App\Enums\VersionSource;
use App\Jobs\BuildVersionJob;
use App\Models\Project;
use App\Models\Version;
use Illuminate\Support\Facades\Queue;

it('creates the next version, makes it current and queues its build', function (): void {
    Queue::fake([BuildVersionJob::class]);
    $project = Project::factory()->create();
    Version::factory()->for($project)->create(['number' => 4]);

    $version = app(RecordVersion::class)->handle($project, str_repeat('a', 40), VersionSource::Chat, 'Nova página');

    expect($version->number)->toBe(5)
        ->and($version->build_status)->toBe(BuildStatus::Pending)
        ->and($project->refresh()->current_version_id)->toBe($version->id);
    Queue::assertPushed(BuildVersionJob::class, fn (BuildVersionJob $job): bool => $job->versionId === $version->id);
});
