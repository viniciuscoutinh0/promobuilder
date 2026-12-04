<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Data\AppData\CompiledQueryData;
use App\Enums\TableAccess;
use App\Exceptions\AppData\InvalidAppManifest;
use App\Services\AppData\AppSchemaRules;
use JsonException;
use stdClass;

/**
 * The app.config.json of a project: which tables of its database the app uses and who sees their
 * rows. Written by the agent, validated at build time, enforced by the gateway. The build adds the
 * compiled db/queries, so the stored manifest is everything the gateway needs for that version.
 *
 *     {"tables": {"tasks": {"access": "per-user"}, "products": {"access": "shared"}}}
 */
final readonly class AppManifestData
{
    public const string FILE = 'app.config.json';

    public const int MAX_TABLES = 50;

    /**
     * @param  array<string, TableAccess>  $tables
     * @param  array<string, CompiledQueryData>  $queries
     */
    private function __construct(private array $tables, private array $queries = []) {}

    public static function fromJson(?string $json): self
    {
        if ($json === null) {
            return new self([]);
        }

        try {
            // Objects stay objects here, so "{}" and "[]" can be told apart.
            $decoded = json_decode($json, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw InvalidAppManifest::because('app.config.json is not valid JSON: '.$exception->getMessage().'.');
        }

        if (! $decoded instanceof stdClass) {
            throw InvalidAppManifest::because('app.config.json must be a JSON object.');
        }

        if (property_exists($decoded, 'collections')) {
            throw InvalidAppManifest::because('"collections" no longer exists: declare database tables under "tables" '
                .'and create them in db/migrations.');
        }

        $tables = $decoded->tables ?? new stdClass;

        if (! $tables instanceof stdClass) {
            throw InvalidAppManifest::because('"tables" must be an object keyed by table name.');
        }

        /** @var array<string, mixed> $asArray */
        $asArray = json_decode((string) json_encode($tables), true);

        return new self(self::parseTables($asArray));
    }

    /**
     * Rebuilds a manifest stored by toArray(); null means the version has none.
     *
     * @param  array<string, mixed>|null  $stored
     */
    public static function fromArray(?array $stored): self
    {
        if ($stored === null) {
            return new self([]);
        }

        $tables = is_array($stored['tables'] ?? null) ? $stored['tables'] : [];
        /** @var array<string, array{sql: string, params: list<string>}> $queries */
        $queries = is_array($stored['queries'] ?? null) ? $stored['queries'] : [];

        return new self(self::parseTables($tables), array_map(CompiledQueryData::fromArray(...), $queries));
    }

    /**
     * @param  array<string, CompiledQueryData>  $queries
     */
    public function withQueries(array $queries): self
    {
        return new self($this->tables, $queries);
    }

    public function access(string $table): ?TableAccess
    {
        return $this->tables[$table] ?? null;
    }

    /**
     * @return list<string>
     */
    public function tableNames(): array
    {
        return array_keys($this->tables);
    }

    /**
     * @return list<string>
     */
    public function perUserTables(): array
    {
        return array_keys(array_filter($this->tables, fn (TableAccess $access): bool => $access === TableAccess::PerUser));
    }

    public function query(string $name): ?CompiledQueryData
    {
        return $this->queries[$name] ?? null;
    }

    /**
     * @return array<string, list<string>> query name => parameters the app sends
     */
    public function queryParameters(): array
    {
        return array_map(fn (CompiledQueryData $query): array => $query->params, $this->queries);
    }

    /**
     * @return array{tables: array<string, array{access: string}>, queries: array<string, array{sql: string, params: list<string>}>}
     */
    public function toArray(): array
    {
        return [
            'tables' => array_map(fn (TableAccess $access): array => ['access' => $access->value], $this->tables),
            'queries' => array_map(fn (CompiledQueryData $query): array => $query->toArray(), $this->queries),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $tables
     * @return array<string, TableAccess>
     */
    private static function parseTables(array $tables): array
    {
        if ($tables !== [] && array_is_list($tables)) {
            throw InvalidAppManifest::because('"tables" must be an object keyed by table name.');
        }

        if (count($tables) > self::MAX_TABLES) {
            throw InvalidAppManifest::because('An app may declare at most '.self::MAX_TABLES.' tables.');
        }

        $parsed = [];

        foreach ($tables as $name => $definition) {
            $name = (string) $name;

            if (! AppSchemaRules::isValidName($name)) {
                throw InvalidAppManifest::because("Invalid table name \"{$name}\": use lowercase letters, digits and underscores, starting with a letter.");
            }

            $access = is_array($definition) && is_string($definition['access'] ?? null)
                ? TableAccess::tryFrom($definition['access'])
                : null;

            if ($access === null) {
                throw InvalidAppManifest::because("Table \"{$name}\" needs \"access\": \"shared\", \"per-user\" or \"read-only\".");
            }

            $parsed[$name] = $access;
        }

        return $parsed;
    }
}
