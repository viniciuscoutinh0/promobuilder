<?php

declare(strict_types=1);

namespace App\Queries\AppData;

use App\Models\Project;
use App\Services\AppData\AppDatabaseSnapshots;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;

/**
 * Snapshots of a project's production database, newest first.
 */
final readonly class AppDatabaseSnapshotsQuery
{
    public function __construct(private AppDatabaseSnapshots $snapshots) {}

    /**
     * @return list<array{name: string, size: int, takenAt: ?CarbonImmutable}>
     */
    public function handle(Project $project): array
    {
        $directory = $this->snapshots->directory($project);

        if (! File::isDirectory($directory)) {
            return [];
        }

        $files = array_filter(File::files($directory), fn (\SplFileInfo $file): bool => preg_match(AppDatabaseSnapshots::NAME_PATTERN, $file->getFilename()) === 1);
        $list = array_map(fn (\SplFileInfo $file): array => ['name' => $file->getFilename(), 'size' => $file->getSize(), 'takenAt' => AppDatabaseSnapshots::takenAt($file->getFilename())], $files);
        usort($list, fn (array $a, array $b): int => strcmp($b['name'], $a['name']));

        return array_values($list);
    }
}
