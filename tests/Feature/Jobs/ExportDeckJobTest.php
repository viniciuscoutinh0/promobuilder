<?php

declare(strict_types=1);

use App\Enums\DeckExportFormat;
use App\Enums\DeckExportStatus;
use App\Exceptions\Exports\ExportFailed;
use App\Jobs\DeliverDeckJob;
use App\Jobs\ExportDeckJob;
use App\Services\Exports\DeckExports;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

it('marks an export the worker stopped at its time limit as too slow, and leaves a finished one alone', function (): void {
    $exports = app(DeckExports::class);
    $running = $exports->running($exports->start(1, 1, 1, DeckExportFormat::Pptx));
    $done = $exports->done($exports->start(1, 1, 2, DeckExportFormat::Pdf), 'PDF');

    (new ExportDeckJob($running->id))->failed(null);
    (new ExportDeckJob($done->id))->failed(null);

    expect($exports->find($running->id))->status->toBe(DeckExportStatus::Failed)->message->toBe(ExportFailed::tookTooLong()->getMessage())
        ->and($exports->find($done->id)->status)->toBe(DeckExportStatus::Done);
});

it('fails an export whose version is gone without calling the exporter', function (): void {
    Http::fake();
    $exports = app(DeckExports::class);
    $export = $exports->start(1, 999, 1, DeckExportFormat::Pdf);

    app()->call([new ExportDeckJob($export->id), 'handle']);

    expect($exports->find($export->id)->message)->toBe(ExportFailed::versionGone()->getMessage());
    Http::assertNothingSent();
});

it('is never handed out again while it runs, and the exports worker takes the exports and the deliveries', function (string $file): void {
    $queues = Str::match('/\n  builder_export_worker:\n(?:    [^\n]*\n)*?    command: [^\n]*--queue=([\w,]+)/', (string) file_get_contents(base_path($file)));

    expect(config('queue.connections.redis.retry_after'))->toBeGreaterThan(DeliverDeckJob::timeoutSeconds())->toBeGreaterThan(ExportDeckJob::TIMEOUT_SECONDS)
        ->and(explode(',', $queues))->toContain(ExportDeckJob::QUEUE, DeliverDeckJob::QUEUE);
})->with(['compose.yaml', 'compose.override.yaml']); // compose.prod.yaml keeps compose.yaml's command.
