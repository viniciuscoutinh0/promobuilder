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
 * Makes the file of one deck export (ADR 0016). One try: a person waits on the screen, and asking
 * again starts a new export.
 */
final class ExportDeckJob implements ShouldQueue
{
    use Queueable;

    public const string QUEUE = 'exports';

    /** The exporter's call and a little to store the file. */
    public const int TIMEOUT_SECONDS = ExporterClient::TIMEOUT_SECONDS + 10;

    public int $tries = 1;

    public int $timeout = self::TIMEOUT_SECONDS;

    public bool $failOnTimeout = true;

    public function __construct(public readonly string $exportId)
    {
        // Its own queue and worker: an export never waits behind an agent's long answer.
        $this->onQueue(self::QUEUE);
    }

    public function handle(DeckExports $exports, ExporterClient $exporter): void
    {
        $export = $exports->find($this->exportId);

        // Gone, or already given up on: the page stopped waiting.
        if ($export === null || $export->status->isFinal()) {
            return;
        }

        $version = Version::query()->find($export->versionId);
        $user = User::query()->find($export->userId);

        if ($version === null) {
            $exports->failed($export, ExportFailed::versionGone());

            return;
        }

        if ($user === null) {
            $exports->failed($export, ExportFailed::userGone());

            return;
        }

        $export = $exports->running($export);

        try {
            $exports->done($export, $exporter->export($version, $user, $export->format));
        } catch (ExportFailed $exception) {
            $exports->failed($export, $exception);
        } catch (Throwable $exception) {
            report($exception);
            $exports->failed($export, ExportFailed::unexpected());
        }
    }

    /**
     * Past the time limit the worker kills handle() before it records anything.
     */
    public function failed(?Throwable $exception): void
    {
        $exports = app(DeckExports::class);
        $export = $exports->find($this->exportId);

        if ($export !== null && ! $export->status->isFinal()) {
            $exports->failed($export, ExportFailed::tookTooLong());
        }
    }
}
