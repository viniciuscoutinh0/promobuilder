<?php

declare(strict_types=1);

namespace App\Actions\Exports;

use App\Data\Exports\DeckExportData;
use App\Enums\DeckExportFormat;
use App\Jobs\ExportDeckJob;
use App\Services\Exports\DeckExports;

/**
 * A person asks for the file of a published deck: the same file while DeckExports keeps it, else a
 * new export on the queue (ADR 0016).
 */
final readonly class RequestDeckExport
{
    public function __construct(private DeckExports $exports) {}

    public function handle(int $projectId, int $versionId, int $userId, DeckExportFormat $format): DeckExportData
    {
        return $this->exports->exclusively($versionId, $userId, $format, function () use ($projectId, $versionId, $userId, $format): DeckExportData {
            $reusable = $this->exports->reusable($versionId, $userId, $format);

            if ($reusable !== null) {
                return $reusable;
            }

            $export = $this->exports->start($projectId, $versionId, $userId, $format);
            ExportDeckJob::dispatch($export->id);

            return $export;
        });
    }
}
