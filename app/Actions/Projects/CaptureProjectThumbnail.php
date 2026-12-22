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

        // Deleted while it was building: its preview no longer opens.
        if ($project->trashed()) {
            return;
        }

        // Only the project's newest version: a newer one takes its own photo, or takes the photo off
        // the card when its build fails (FailBuild).
        if (Version::query()->newerThan($version)->exists()) {
            return;
        }

        $photo = $this->exporter->screenshot($version);

        // Again after the photo: a newer version may have arrived meanwhile.
        if (Version::query()->newerThan($version)->doesntExist()) {
            $this->thumbnails->store($project, $photo);
        }
    }
}
