<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Models\Project;
use App\Models\Version;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Deletes the build folders nothing serves any more: the builder writes a preview and a published
 * build for every version, public/ uploads included. Kept: the preview of the latest build, the
 * published builds of the versions the publish dialog offers and of every deployed version (a
 * rollback), and anything newer, which a build may be writing.
 */
final readonly class PruneBuilds
{
    /**
     * @return int Folders deleted.
     */
    public function handle(): int
    {
        $root = rtrim((string) config('promobuilder.builds_path'), '/');
        $deleted = 0;

        foreach (Project::withTrashed()->select(['id', 'public_id'])->lazyById() as $project) {
            $base = "{$root}/{$project->public_id}";
            $latest = $project->versions()->built()->max('number');

            if ($latest === null || ! File::isDirectory($base)) {
                continue;
            }

            $publishable = $project->versions()->built()->latest('number')->limit(Version::PUBLISHABLE_COUNT)->pluck('number');
            $deployed = $project->versions()->whereIn('id', $project->deployments()->whereNotNull('version_id')->select('version_id'))->pluck('number');
            $keepLive = [...$publishable->all(), ...$deployed->all()];

            $deleted += $this->deleteOlder($base, (int) $latest, [(int) $latest]);
            $deleted += $this->deleteOlder("{$base}/live", (int) $latest, array_map(intval(...), $keepLive));
        }

        return $deleted;
    }

    /**
     * @param  list<int>  $keep  Version numbers kept below $latest.
     */
    private function deleteOlder(string $directory, int $latest, array $keep): int
    {
        $deleted = 0;

        foreach (File::isDirectory($directory) ? File::directories($directory) : [] as $folder) {
            $name = basename($folder);

            // Only version folders: "live" and anything else stay.
            if (preg_match('/^[1-9]\d*$/', $name) !== 1 || (int) $name >= $latest || in_array((int) $name, $keep, true)) {
                continue;
            }

            // The builder writes these as its own user: a scheduler that may not delete them must say so.
            if (! File::deleteDirectory($folder)) {
                Log::warning("Could not delete the build folder {$folder}.");

                continue;
            }

            $deleted++;
        }

        return $deleted;
    }
}
