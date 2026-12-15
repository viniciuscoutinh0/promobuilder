<?php

declare(strict_types=1);

use App\Actions\Projects\CaptureProjectThumbnail;
use App\Exceptions\Exports\ExportFailed;
use App\Jobs\CaptureProjectThumbnailJob;
use App\Models\Version;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;

it('runs on a queue the export worker listens to, after the deck exports', function (string $file): void {
    $queues = Str::match('/\n  builder_export_worker:\n(?:    [^\n]*\n)*?    command: [^\n]*--queue=([\w,]+)/', (string) file_get_contents(base_path($file)));

    expect(explode(',', $queues))->toContain(CaptureProjectThumbnailJob::QUEUE)
        ->and(last(explode(',', $queues)))->toBe(CaptureProjectThumbnailJob::QUEUE)
        ->and(config('queue.connections.redis.retry_after'))->toBeGreaterThan(CaptureProjectThumbnailJob::TIMEOUT_SECONDS);
})->with(['compose.yaml', 'compose.override.yaml']);

it('reports a photo the exporter could not take, without failing the job', function (): void {
    Exceptions::fake();
    $version = Version::factory()->create();
    $action = Mockery::mock(CaptureProjectThumbnail::class);
    $action->shouldReceive('handle')->once()->andThrow(ExportFailed::unexpected());

    (new CaptureProjectThumbnailJob($version->id))->handle($action);

    Exceptions::assertReported(ExportFailed::class);
});

it('does nothing for a version that is gone', function (): void {
    $action = Mockery::mock(CaptureProjectThumbnail::class);
    $action->shouldNotReceive('handle');

    (new CaptureProjectThumbnailJob(999))->handle($action);
});
