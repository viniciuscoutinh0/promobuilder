<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Data\AppData\AppTableSchemaData;
use App\Exceptions\AppData\InvalidAppSql;
use PDO;

/**
 * Reads the structure of an app's SQLite database and checks the platform's rules on it.
 */
final readonly class AppSchema
{
    public const string NAME_PATTERN = '/^[a-z][a-z0-9_]{0,62}\z/';

    /**
     * Columns the gateway fills: every table has them.
     *
     * @var array<string, string> name => required type
     */
    public const array SYSTEM_COLUMNS = ['id' => 'INTEGER', 'owner_id' => 'INTEGER', 'created_at' => 'TEXT', 'updated_at' => 'TEXT'];

    private const array ALLOWED_TYPES = ['INTEGER', 'INT', 'REAL', 'TEXT', 'ANY'];

    /**
     * The app's tables (platform tables "_..." and SQLite's own left out), by name.
     *
     * @return array<string, AppTableSchemaData>
     */
    public function tables(PDO $db): array
    {
        $rows = $db->query("SELECT name, strict FROM pragma_table_list WHERE schema = 'main' AND type = 'table' "
            ."AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\' AND name NOT LIKE '\\_%' ESCAPE '\\' ORDER BY name")->fetchAll();

        $tables = [];

        foreach ($rows as $row) {
            $name = (string) $row['name'];
            $tables[$name] = new AppTableSchemaData($name, (bool) $row['strict'], $this->columns($db, $name), $this->indexes($db, $name));
        }

        return $tables;
    }

    /**
     * Every rule broken, in one message, so the agent can fix them all at once.
     */
    public function validate(PDO $db): void
    {
        $problems = [];

        foreach ($this->tables($db) as $table) {
            foreach ($this->problems($table) as $problem) {
                $problems[] = "Table \"{$table->name}\": {$problem}";
            }
        }

        if ($problems !== []) {
            throw InvalidAppSql::because(implode("\n", $problems));
        }
    }

    /**
     * @return array<string, int> table => row count
     */
    public function rowCounts(PDO $db): array
    {
        $counts = [];

        foreach (array_keys($this->tables($db)) as $table) {
            $counts[$table] = (int) $db->query("SELECT count(*) FROM \"{$table}\"")->fetchColumn();
        }

        return $counts;
    }

    /**
     * @return list<string>
     */
    private function problems(AppTableSchemaData $table): array
    {
        $problems = [];

        if (preg_match(self::NAME_PATTERN, $table->name) !== 1) {
            $problems[] = 'use a lowercase snake_case name.';
        }

        if (! $table->strict) {
            $problems[] = 'create it with STRICT at the end: CREATE TABLE ... (...) STRICT.';
        }

        $columns = array_column($table->columns, null, 'name');

        foreach (self::SYSTEM_COLUMNS as $name => $type) {
            $column = $columns[$name] ?? null;

            if ($column === null || $column['type'] !== $type || ($name === 'id' && ! $column['primaryKey'])) {
                $problems[] = $name === 'id'
                    ? 'needs "id INTEGER PRIMARY KEY".'
                    : "needs the column \"{$name} {$type}\" (the platform fills it).";
            }
        }

        foreach ($table->columns as $column) {
            if (preg_match(self::NAME_PATTERN, $column['name']) !== 1) {
                $problems[] = "column \"{$column['name']}\" needs a lowercase snake_case name.";
            }

            if (! in_array($column['type'], self::ALLOWED_TYPES, true)) {
                $problems[] = "column \"{$column['name']}\" has type {$column['type']}; use INTEGER, REAL, TEXT or ANY (no BLOB).";
            }
        }

        return $problems;
    }

    /**
     * @return list<array{name: string, type: string, notNull: bool, primaryKey: bool, default: ?string}>
     */
    private function columns(PDO $db, string $table): array
    {
        $statement = $db->prepare('SELECT name, type, "notnull", pk, dflt_value FROM pragma_table_xinfo(?) WHERE hidden = 0 ORDER BY cid');
        $statement->execute([$table]);

        return array_map(fn (array $row): array => [
            'name' => (string) $row['name'],
            'type' => strtoupper((string) $row['type']),
            'notNull' => (bool) $row['notnull'],
            'primaryKey' => (int) $row['pk'] > 0,
            'default' => $row['dflt_value'] === null ? null : (string) $row['dflt_value'],
        ], $statement->fetchAll());
    }

    /**
     * @return list<array{name: string, unique: bool, columns: list<string>}>
     */
    private function indexes(PDO $db, string $table): array
    {
        $statement = $db->prepare("SELECT name, \"unique\" FROM pragma_index_list(?) WHERE origin = 'c' ORDER BY name");
        $statement->execute([$table]);
        $columns = $db->prepare('SELECT name FROM pragma_index_info(?) ORDER BY seqno');

        return array_map(function (array $row) use ($columns): array {
            $columns->execute([$row['name']]);

            return ['name' => (string) $row['name'], 'unique' => (bool) $row['unique'], 'columns' => array_map('strval', $columns->fetchAll(PDO::FETCH_COLUMN))];
        }, $statement->fetchAll());
    }
}
