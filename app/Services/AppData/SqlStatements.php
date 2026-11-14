<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Data\AppData\MigrationStatementData;
use App\Enums\MigrationStatementKind;
use App\Exceptions\AppData\InvalidAppSql;

/**
 * Reads SQL written by the agent for an app's SQLite database: splits it into statements and
 * accepts only the allowlisted shapes. Structure (STRICT, required columns) is checked afterwards
 * on the real database by AppSchema.
 */
final class SqlStatements
{
    /** Identifier, optionally double-quoted; no schema prefix ("main."), no reserved names. */
    private const string NAME = '"?([a-z][a-z0-9_]{0,62})"?';

    /**
     * @var array<string, MigrationStatementKind>
     */
    private const array MIGRATION_PATTERNS = [
        '/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?'.self::NAME.'\s*\(/i' => MigrationStatementKind::CreateTable,
        '/^ALTER\s+TABLE\s+'.self::NAME.'\s+ADD\s+(?!CONSTRAINT\b)/i' => MigrationStatementKind::AddColumn,
        '/^ALTER\s+TABLE\s+'.self::NAME.'\s+DROP\s+/i' => MigrationStatementKind::DropColumn,
        '/^DROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?'.self::NAME.'$/i' => MigrationStatementKind::DropTable,
        '/^CREATE\s+(?:UNIQUE\s+)?INDEX\s+(?:IF\s+NOT\s+EXISTS\s+)?'.self::NAME.'\s+ON\s+'.self::NAME.'\s*\(/i' => MigrationStatementKind::CreateIndex,
        '/^DROP\s+INDEX\s+(?:IF\s+EXISTS\s+)?'.self::NAME.'$/i' => MigrationStatementKind::DropIndex,
        '/^INSERT\s+(?:OR\s+IGNORE\s+)?INTO\s+'.self::NAME.'[\s(]/i' => MigrationStatementKind::Insert,
    ];

    /**
     * Statements without comments, in order. Quotes and comments are honored, so ";" inside them
     * does not split.
     *
     * @return list<string>
     */
    public static function split(string $sql): array
    {
        $statements = [];
        $current = '';
        $length = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';

            if ($char === '-' && $next === '-') {
                $end = strpos($sql, "\n", $i);
                $i = $end === false ? $length : $end;
                $current .= ' ';

                continue;
            }

            if ($char === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);

                if ($end === false) {
                    throw InvalidAppSql::because('A /* comment is never closed.');
                }

                $i = $end + 1;
                $current .= ' ';

                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`' || $char === '[') {
                $close = $char === '[' ? ']' : $char;
                $end = self::closingQuote($sql, $i, $close);
                $current .= substr($sql, $i, $end - $i + 1);
                $i = $end;

                continue;
            }

            if ($char === ';') {
                self::push($statements, $current);
                $current = '';

                continue;
            }

            $current .= $char;
        }

        self::push($statements, $current);

        return $statements;
    }

    public static function classifyMigration(string $statement): MigrationStatementData
    {
        foreach (self::MIGRATION_PATTERNS as $pattern => $kind) {
            if (preg_match($pattern, $statement, $matches) !== 1) {
                continue;
            }

            // Seed rows are literal VALUES: INSERT ... SELECT could copy platform tables into the app's.
            if ($kind === MigrationStatementKind::Insert && preg_match('/\bSELECT\b/i', self::withoutStrings($statement)) === 1) {
                throw InvalidAppSql::because('Seed rows must use INSERT ... VALUES, not INSERT ... SELECT: '.self::preview($statement));
            }

            // CREATE INDEX names the index first and the table second.
            $table = $kind === MigrationStatementKind::CreateIndex ? $matches[2] : $matches[1];

            if (str_starts_with($table, 'sqlite_') || ($kind === MigrationStatementKind::CreateIndex && str_starts_with($matches[1], 'sqlite_'))) {
                throw InvalidAppSql::because("Names starting with \"sqlite_\" are reserved: {$table}.");
            }

            return new MigrationStatementData($kind, $table, $statement);
        }

        throw InvalidAppSql::because('Statement not allowed in a migration (use CREATE TABLE ... STRICT, ALTER TABLE ADD/DROP COLUMN, '
            .'DROP TABLE, CREATE/DROP INDEX or INSERT, with lowercase snake_case names): '.self::preview($statement));
    }

    /**
     * The single SELECT (or WITH ... SELECT) of a project query.
     */
    public static function readQuery(string $sql): string
    {
        $statements = self::split($sql);

        if (count($statements) !== 1) {
            throw InvalidAppSql::because('A query file must hold exactly one SELECT statement.');
        }

        if (preg_match('/^(?:SELECT|WITH)\b/i', $statements[0]) !== 1) {
            throw InvalidAppSql::because('A query must start with SELECT or WITH: '.self::preview($statements[0]));
        }

        $code = self::withoutStrings($statements[0]);

        // Per-user tables are shadowed by filtered TEMP views when the query runs: a schema prefix
        // ("main.tasks") would reach the unfiltered table.
        if (preg_match('/(?:\bmain\b|"main"|\[main\]|`main`|\btemp(?:orary)?\b|"temp(?:orary)?"|\[temp(?:orary)?\]|`temp(?:orary)?`)\s*\./i', $code) === 1) {
            throw InvalidAppSql::because('Do not prefix tables with a schema name (main., temp.).');
        }

        if (preg_match('/\bsqlite_\w+/i', $code) === 1) {
            throw InvalidAppSql::because('Queries may not read SQLite\'s own tables (sqlite_...).');
        }

        if (preg_match('/(?<![:\w]):[a-z0-9_]*[A-Z]\w*/', $code) === 1) {
            throw InvalidAppSql::because('Use lowercase snake_case parameter names (:since, not :Since).');
        }

        return $statements[0];
    }

    /**
     * Named parameters (":name") outside strings and quoted identifiers, in order of appearance.
     *
     * @return list<string>
     */
    public static function parameters(string $statement): array
    {
        $unquoted = (string) preg_replace(['/\'(?:[^\']|\'\')*\'/', '/"(?:[^"]|"")*"/', '/`[^`]*`/', '/\[[^\]]*\]/'], "''", $statement);
        preg_match_all('/(?<![:\w]):([a-z_][a-z0-9_]{0,62})\b/i', $unquoted, $matches);

        return array_values(array_unique(array_map('strtolower', $matches[1])));
    }

    /**
     * The statement with single-quoted string literals emptied, identifiers kept.
     */
    private static function withoutStrings(string $statement): string
    {
        return (string) preg_replace('/\'(?:[^\']|\'\')*\'/', "''", $statement);
    }

    private static function closingQuote(string $sql, int $start, string $close): int
    {
        $length = strlen($sql);

        for ($i = $start + 1; $i < $length; $i++) {
            if ($sql[$i] !== $close) {
                continue;
            }

            // A doubled quote is an escaped quote ('it''s').
            if ($close !== ']' && ($sql[$i + 1] ?? '') === $close) {
                $i++;

                continue;
            }

            return $i;
        }

        throw InvalidAppSql::because("A {$sql[$start]} quote is never closed.");
    }

    /**
     * @param  list<string>  $statements
     */
    private static function push(array &$statements, string $statement): void
    {
        // Only trimmed: collapsing whitespace would also change the text inside string literals.
        $trimmed = trim($statement);

        if ($trimmed !== '') {
            $statements[] = $trimmed;
        }
    }

    private static function preview(string $statement): string
    {
        return mb_strimwidth($statement, 0, 120, '…');
    }
}
