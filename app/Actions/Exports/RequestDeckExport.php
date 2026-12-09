<?php

declare(strict_types=1);

namespace App\Actions\Exports;

use App\Data\Exports\DeckExportData;
use App\Enums\DeckExportFormat;
use App\Jobs\ExportDeckJob;
use App\Models\User;
use App\Models\Version;
use App\Services\Exports\DeckExports;

/**
 * A person asks for the file of a published deck: the same file for five minutes, else a new export
 * on the queue (ADR 0016).
 */
final readonly class RequestDeckExport
{
    public function __construct(private DeckExports $exports) {}

    public function handle(Version $version, User $user, DeckExportFormat $format): DeckExportData
    {
        $export = $this->exports->exclusively($version, $user, $format, function () use ($version, $user, $format): ?DeckExportData {
            if ($this->exports->reusable($version, $user, $format) !== null) {
                return null;
            }

            return $this->exports->start($version, $user, $format);
        });

        if ($export === null) {
            return $this->exports->reusable($version, $user, $format) ?? throw new \LogicException('The reusable export vanished.');
        }

        ExportDeckJob::dispatch($export->id);

        // On the sync queue (tests, evals) the job already ran.
        return $this->exports->find($export->id) ?? $export;
    }
}
