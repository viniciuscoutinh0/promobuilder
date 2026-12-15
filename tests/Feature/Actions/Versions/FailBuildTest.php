<?php

declare(strict_types=1);

use App\Actions\Versions\FailBuild;
use App\Enums\BuildFailure;
use App\Enums\BuildStatus;
use App\Events\VersionUpdated;
use App\Models\Version;
use App\Services\Files\ProjectThumbnails;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

it('fails an unfinished build with its reason and tells the page', function (): void {
    Event::fake([VersionUpdated::class]);
    $version = Version::factory()->pendingBuild()->create();

    $failed = app(FailBuild::class)->handle($version, BuildFailure::Internal, 'down');

    expect($failed)->toBeTrue()
        ->and($version->refresh()->build_status)->toBe(BuildStatus::Failed)
        ->and($version->build_failure)->toBe(BuildFailure::Internal)
        ->and($version->build_log)->toBe('down');
    Event::assertDispatched(VersionUpdated::class);
});

it('keeps a finished build as it is', function (): void {
    Event::fake([VersionUpdated::class]);
    $version = Version::factory()->create(['build_status' => BuildStatus::Succeeded]);

    $failed = app(FailBuild::class)->handle($version, BuildFailure::Internal, 'down');

    expect($failed)->toBeFalse()
        ->and($version->refresh()->build_status)->toBe(BuildStatus::Succeeded);
    Event::assertNotDispatched(VersionUpdated::class);
});

it('takes the photo off the project card when the newest version fails, so the card shows the initial', function (): void {
    Storage::fake('local');
    $old = Version::factory()->pendingBuild()->create(['number' => 1]);
    $newest = Version::factory()->pendingBuild()->for($old->project)->create(['number' => 2]);
    $thumbnails = app(ProjectThumbnails::class);
    $thumbnails->store($old->project, 'jpeg-bytes');

    app(FailBuild::class)->handle($old, BuildFailure::Internal, 'down');
    expect($thumbnails->takenAt($old->project))->not->toBeNull();

    app(FailBuild::class)->handle($newest, BuildFailure::Internal, 'down');
    expect($thumbnails->takenAt($old->project))->toBeNull();
});
