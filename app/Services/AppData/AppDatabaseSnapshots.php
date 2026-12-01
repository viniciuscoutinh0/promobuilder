<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Exceptions\AppData\SnapshotNotFound;
use App\Models\Project;
use Carbon\CarbonImmutable;

/**
 * Where the production snapshots of a project live: {backups_path}/{public_id}/{name}.sqlite.
 */
final readonly class AppDatabaseSnapshots
{
    public const string NAME_PATTERN = '/^\d{4}-\d{2}-\d{2}_\d{6}(?:-antes-de-restaurar)?\.sqlite\z/';

    /**
     * When a snapshot was taken, read from its name (file times change when backups are copied).
     */
    public static function takenAt(string $name): ?CarbonImmutable
    {
        return preg_match(self::NAME_PATTERN, $name) === 1
            ? CarbonImmutable::createFromFormat('Y-m-d_His', substr($name, 0, 17)) ?: null
            : null;
    }

    public function directory(Project $project): string
    {
        return rtrim((string) config('promobuilder.app_databases.backups_path'), '/')."/{$project->public_id}";
    }

    /**
     * Path of an existing snapshot; anything else (other names, other folders) is not found.
     */
    public function path(Project $project, string $name): string
    {
        $path = $this->directory($project).'/'.$name;

        if (preg_match(self::NAME_PATTERN, $name) !== 1 || ! is_file($path)) {
            throw SnapshotNotFound::named($name);
        }

        return $path;
    }
}
