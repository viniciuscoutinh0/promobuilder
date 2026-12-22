<?php

declare(strict_types=1);

use App\Actions\Projects\CaptureProjectThumbnail;
use App\Exceptions\Exports\ExportFailed;
use App\Models\Project;
use App\Models\Version;
use App\Services\Auth\ExportTokens;
use App\Services\Exports\ExporterClient;
use App\Services\Files\ProjectThumbnails;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    config()->set('services.exporter.url', 'http://exporter.test');
    config()->set('services.exporter.token', str_repeat('e', 64));
    Storage::fake('local');
});

it('photographs the preview of the newest built version through nginx export port', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create(['number' => 2]);
    $sent = null;
    Http::fake(['exporter.test/screenshot' => function (Request $request) use (&$sent) {
        $sent = $request->data();

        return Http::response('jpeg-bytes', 200, ['Content-Type' => 'image/jpeg']);
    }]);

    app(CaptureProjectThumbnail::class)->handle($version);

    expect($sent['url'])->toBe("http://{$project->public_id}.preview.test:".ExporterClient::NGINX_EXPORT_PORT.'/')
        ->and(app(ExportTokens::class)->findPreviewVersion($sent['token'])?->id)->toBe($version->id)
        ->and(app(ExportTokens::class)->find($sent['token']))->toBeNull()
        ->and(Storage::disk('local')->get(app(ProjectThumbnails::class)->path($project)))->toBe('jpeg-bytes');
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer '.str_repeat('e', 64)));
});

it('skips a version that is no longer the newest build', function (): void {
    $project = Project::factory()->create();
    $old = Version::factory()->for($project)->create(['number' => 1]);
    Version::factory()->for($project)->create(['number' => 2]);
    Http::fake();

    app(CaptureProjectThumbnail::class)->handle($old);

    Http::assertNothingSent();
    expect(app(ProjectThumbnails::class)->takenAt($project))->toBeNull();
});

it('drops its photo when a newer version is built while it is taken', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create(['number' => 1]);
    Http::fake(['exporter.test/screenshot' => function () use ($project) {
        Version::factory()->for($project)->create(['number' => 2]);

        return Http::response('old-photo');
    }]);

    app(CaptureProjectThumbnail::class)->handle($version);

    expect(app(ProjectThumbnails::class)->takenAt($project))->toBeNull();
});

it('skips an older build once a newer version exists, even before that one is built', function (): void {
    $project = Project::factory()->create();
    $built = Version::factory()->for($project)->create(['number' => 1]);
    Version::factory()->pendingBuild()->for($project)->create(['number' => 2]);
    Http::fake();

    app(CaptureProjectThumbnail::class)->handle($built);

    Http::assertNothingSent();
});

it('keeps the last photo when the exporter fails', function (): void {
    $project = Project::factory()->create();
    $version = Version::factory()->for($project)->create();
    Storage::disk('local')->put(app(ProjectThumbnails::class)->path($project), 'old');
    Http::fake(['exporter.test/screenshot' => Http::response(['error' => 'timeout'], 504)]);

    expect(fn () => app(CaptureProjectThumbnail::class)->handle($version))->toThrow(ExportFailed::class)
        ->and(Storage::disk('local')->get(app(ProjectThumbnails::class)->path($project)))->toBe('old');
});

it('takes no photo of a project deleted while it was building', function (): void {
    $version = Version::factory()->create();
    $version->project->delete();
    Http::fake();

    app(CaptureProjectThumbnail::class)->handle($version);

    Http::assertNothingSent();
});
