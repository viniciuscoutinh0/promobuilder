<?php

declare(strict_types=1);

namespace App\Services\Files;

use App\Models\Project;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The photo of each project's app on its card in the project grid (docs/design.md, "Layout
 * inspirado no Lovable"): one JPEG per project, replaced after each successful build.
 */
final readonly class ProjectThumbnails
{
    private const string DISK = 'local';

    public function path(Project $project): string
    {
        return "thumbnails/{$project->public_id}.jpg";
    }

    public function store(Project $project, string $jpeg): void
    {
        $this->disk()->put($this->path($project), $jpeg);
    }

    public function forget(Project $project): void
    {
        $this->disk()->delete($this->path($project));
    }

    /**
     * When the photo last changed, to tell browsers a new one exists; null while there is none.
     */
    public function takenAt(Project $project): ?int
    {
        return rescue(fn (): int => $this->disk()->lastModified($this->path($project)), null, report: false);
    }

    public function response(Project $project): StreamedResponse
    {
        // The address carries the version, so the browser may keep it; private, as it shows the project.
        return $this->disk()->response($this->path($project), headers: [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk(self::DISK);
    }
}
