<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Exceptions\AppData\SnapshotNotFound;
use App\Models\Project;
use Carbon\CarbonImmutable;

final readonly class AppDatabaseSnapshots
{
    /** Names start with the time taken, so sorting by name sorts by time. */
    private const string TIME_FORMAT = 'Y-m-d_His';

    private const string BEFORE_RESTORE = '-antes-de-restaurar';

    public const string NAME_PATTERN = '/^\d{4}-\d{2}-\d{2}_\d{6}(?:'.self::BEFORE_RESTORE.')?\.sqlite\z/';

    public static function name(CarbonImmutable $takenAt, bool $beforeRestore = false): string
    {
        return $takenAt->format(self::TIME_FORMAT).($beforeRestore ? self::BEFORE_RESTORE : '').'.sqlite';
    }

    /**
     * Read from the name: file times change when backups are copied.
     */
    public static function takenAt(string $name): ?CarbonImmutable
    {
        return preg_match(self::NAME_PATTERN, $name) === 1
            ? CarbonImmutable::createFromFormat(self::TIME_FORMAT, substr($name, 0, strlen('YYYY-mm-dd_HHiiss'))) ?: null
            : null;
    }

    public function directory(Project $project): string
    {
        return rtrim((string) config('promobuilder.app_databases.backups_path'), '/')."/{$project->public_id}";
    }

    public function path(Project $project, string $name): string
    {
        $path = $this->directory($project).'/'.$name;

        if (preg_match(self::NAME_PATTERN, $name) !== 1 || ! is_file($path)) {
            throw SnapshotNotFound::named($name);
        }

        return $path;
    }
}
