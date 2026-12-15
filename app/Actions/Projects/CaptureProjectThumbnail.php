<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Exceptions\Exports\ExportFailed;
use App\Models\Version;
use App\Services\Exports\ExporterClient;
use App\Services\Files\ProjectThumbnails;

/**
 * Photographs a version's preview for its project's card (docs/design.md, "Layout inspirado no
 * Lovable"). The exporter opens the build without any data, so the card never shows what a member
 * may not see.
 */
final readonly class CaptureProjectThumbnail
{
    public function __construct(
        private ExporterClient $exporter,
        private ProjectThumbnails $thumbnails,
    ) {}

    /**
     * @throws ExportFailed
     */
    public function handle(Version $version): void
    {
        $project = $version->project()->firstOrFail();

        // A newer build took (or will take) the photo: never replace it with an older one.
        if ($project->latestBuiltVersion()->value('id') !== $version->id) {
            return;
        }

        $this->thumbnails->store($project, $this->exporter->screenshot($version));
    }
}
