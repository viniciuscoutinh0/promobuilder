<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Exceptions\Exports\ExportFailed;
use App\Models\User;
use App\Models\Version;
use App\Services\Exports\DeckExports;
use App\Services\Exports\ExporterClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Makes the file of one deck export (ADR 0016). One try within 120 s: a person waits on the screen,
 * and asking again starts a new export.
 */
final class ExportDeckJob implements ShouldQueue
{
    use Queueable;

    public const string QUEUE = 'exports';

    public int $tries = 1;

    public int $timeout = 120;

    public bool $failOnTimeout = true;

    public function __construct(public readonly string $exportId)
    {
        // Their own queue and worker: an export never waits behind an agent's long answer.
        $this->onQueue(self::QUEUE);
    }

    public function handle(DeckExports $exports, ExporterClient $exporter): void
    {
        $export = $exports->find($this->exportId);
        $version = $export === null ? null : Version::query()->find($export->versionId);
        $user = $export === null ? null : User::query()->find($export->userId);

        if ($export === null) {
            return;
        }

        if ($version === null || $user === null) {
            $exports->failed($export, 'A versão publicada mudou. Recarregue a apresentação e tente de novo.');

            return;
        }

        $export = $exports->running($export);

        try {
            $exports->done($export, $exporter->export($version, $user, $export->format));
        } catch (ExportFailed $exception) {
            $exports->failed($export, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            $exports->failed($export, ExportFailed::unexpected()->getMessage());
        }
    }

    public function failed(?Throwable $exception): void
    {
        $exports = app(DeckExports::class);
        $export = $exports->find($this->exportId);

        // Only the time limit gets here: every other failure is caught in handle().
        if ($export !== null && ! $export->status->isFinal()) {
            $exports->failed($export, ExportFailed::tookTooLong()->getMessage());
        }
    }
}
