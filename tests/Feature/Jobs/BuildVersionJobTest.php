<?php

declare(strict_types=1);

use App\Actions\Versions\BuildVersion;
use App\Enums\BuildFailure;
use App\Enums\BuildStatus;
use App\Exceptions\Builder\BuilderUnavailable;
use App\Jobs\BuildVersionJob;
use App\Models\Version;
use Illuminate\Support\Facades\Http;

it('builds the version only once when the job runs twice', function (): void {
    config()->set('services.builder.url', 'http://builder.test');
    Http::fake(['builder.test/build' => Http::response(['ok' => true, 'log' => ''])]);
    $version = Version::factory()->pendingBuild()->create();
    $job = new BuildVersionJob($version->id);

    $job->handle(app(BuildVersion::class));
    $job->handle(app(BuildVersion::class));

    Http::assertSentCount(1);
    expect($version->refresh()->build_status)->toBe(BuildStatus::Succeeded);
});

it('ignores a version that no longer exists', function (): void {
    Http::fake();

    (new BuildVersionJob(999))->handle(app(BuildVersion::class));

    Http::assertNothingSent();
});

it('marks an unfinished build as failed after the last attempt', function (): void {
    $version = Version::factory()->pendingBuild()->create();

    (new BuildVersionJob($version->id))->failed(BuilderUnavailable::because('down'));
    (new BuildVersionJob(999))->failed(BuilderUnavailable::because('down'));

    expect($version->refresh()->build_status)->toBe(BuildStatus::Failed)
        ->and($version->build_failure)->toBe(BuildFailure::Internal);
});
