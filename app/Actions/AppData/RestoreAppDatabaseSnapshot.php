<?php

declare(strict_types=1);

namespace App\Actions\AppData;

use App\Enums\AppDataAuditAction;
use App\Enums\AppEnvironment;
use App\Models\Project;
use App\Models\User;
use App\Services\AppData\AppDatabase;
use App\Services\AppData\AppDatabaseSnapshots;
use App\Services\AppData\AppSchema;
use App\Services\AppData\AppSchemaRules;

/**
 * Puts a snapshot back in production. The current state becomes a snapshot first. The tables are
 * copied inside the live database in one transaction instead of swapping files, so connections the
 * gateway holds never keep writing into a replaced file.
 */
final readonly class RestoreAppDatabaseSnapshot
{
    public function __construct(
        private AppDatabase $databases,
        private AppDatabaseSnapshots $snapshots,
        private AppSchema $schema,
        private SnapshotAppDatabase $snapshot,
        private RecordAppDataAudit $audit,
    ) {}

    public function handle(Project $project, User $user, string $name): void
    {
        $source = $this->snapshots->path($project, $name);
        $this->snapshot->handle($project, '-antes-de-restaurar');

        $db = $this->databases->connect($project, AppEnvironment::Production);
        $db->exec('PRAGMA foreign_keys = OFF');
        $db->prepare('ATTACH DATABASE ? AS snapshot')->execute([$source]);

        try {
            $db->exec('BEGIN IMMEDIATE');

            foreach ([...array_keys($this->schema->tables($db)), AppSchemaRules::MIGRATIONS_TABLE] as $table) {
                $db->exec('DROP TABLE IF EXISTS '.AppSchemaRules::quote($table));
            }

            // Tables first, then their indexes; SQLite's own objects are recreated by SQLite.
            $objects = $db->query('SELECT type, name, sql FROM snapshot.sqlite_schema WHERE sql IS NOT NULL '
                ."AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\' AND type IN ('table', 'index') ORDER BY type = 'index', rowid")->fetchAll();

            foreach ($objects as $object) {
                // Snapshots are copies the platform made of a validated schema; names are checked anyway.
                if ($object['name'] !== AppSchemaRules::MIGRATIONS_TABLE && ! AppSchemaRules::isValidName((string) $object['name'])) {
                    throw new \RuntimeException("Unexpected object \"{$object['name']}\" in snapshot.");
                }

                $db->exec($object['sql']);

                if ($object['type'] === 'table') {
                    // Stored columns only: generated ones are computed again by SQLite.
                    $columns = $db->prepare('SELECT name FROM snapshot.pragma_table_xinfo(?) WHERE hidden = 0 ORDER BY cid');
                    $columns->execute([$object['name']]);
                    $list = implode(', ', array_map(AppSchemaRules::quote(...), $columns->fetchAll(\PDO::FETCH_COLUMN)));
                    $name = AppSchemaRules::quote((string) $object['name']);
                    $db->exec("INSERT INTO main.{$name} ({$list}) SELECT {$list} FROM snapshot.{$name}");
                }
            }

            $db->exec('COMMIT');
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->exec('ROLLBACK');
            }

            throw $exception;
        } finally {
            $db->exec('DETACH DATABASE snapshot');
            $db->exec('PRAGMA foreign_keys = ON');
        }

        $this->audit->handle($project, $user, AppEnvironment::Production, AppDataAuditAction::Restore, after: ['snapshot' => $name]);
    }
}
