<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Projects\CaptureProjectThumbnail;
use App\Exceptions\Exports\ExportFailed;
use App\Models\Version;
use App\Services\Exports\ExporterClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Photographs a successful build for the project's card. One try: the card keeps its last photo,
 * and the next build takes another.
 */
final class CaptureProjectThumbnailJob implements ShouldQueue
{
    use Queueable;

    /** Last on the export worker: a person waiting on a deck export goes first. */
    public const string QUEUE = 'thumbnails';

    public const int TIMEOUT_SECONDS = ExporterClient::SCREENSHOT_TIMEOUT_SECONDS + 10;

    public int $tries = 1;

    public int $timeout = self::TIMEOUT_SECONDS;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $versionId)
    {
        $this->onQueue(self::QUEUE);
    }

    public function handle(CaptureProjectThumbnail $action): void
    {
        $version = Version::query()->find($this->versionId);

        if ($version === null) {
            return;
        }

        try {
            $action->handle($version);
        } catch (ExportFailed $exception) {
            Log::warning('Project thumbnail not taken: '.$exception->getMessage(), ['version_id' => $version->id]);
        }
    }
}
