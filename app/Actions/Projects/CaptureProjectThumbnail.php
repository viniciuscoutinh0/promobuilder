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

        if (! $this->isNewestBuild($version)) {
            return;
        }

        $photo = $this->exporter->screenshot($version);

        // Again after the photo: a newer build may have taken and stored its own meanwhile.
        if ($this->isNewestBuild($version)) {
            $this->thumbnails->store($project, $photo);
        }
    }

    private function isNewestBuild(Version $version): bool
    {
        return (int) Version::query()->where('project_id', $version->project_id)->built()->max('number') === $version->number;
    }
}
