<?php

declare(strict_types=1);

use App\Actions\Versions\FailBuild;
use App\Enums\BuildFailure;
use App\Enums\BuildStatus;
use App\Events\VersionUpdated;
use App\Models\Version;
use Illuminate\Support\Facades\Event;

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
