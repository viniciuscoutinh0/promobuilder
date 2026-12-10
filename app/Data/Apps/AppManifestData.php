<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Data\AppData\CompiledQueryData;
use App\Enums\ProjectKind;
use App\Enums\TableAccess;
use App\Exceptions\AppData\InvalidAppManifest;
use App\Models\User;
use App\Services\AppData\AppSchemaRules;
use App\Services\Builder\BuilderContract;
use JsonException;
use stdClass;

final readonly class AppManifestData
{
    public const int MAX_TABLES = 50;

    public const int MAX_ROLES = 20;

    public const int MAX_ROLE_NAME = 40;

    /** Built into every app: who holds it assigns the app's roles. The project owner always does (ADR 0013). */
    public const string ADMIN_ROLE = 'admin';

    private const int MAX_ROLE_DESCRIPTION = 200;

    /**
     * @param  array<string, AppTableRulesData>  $tables
     * @param  array<string, CompiledQueryData>  $queries
     * @param  array<string, string>  $roles  name => description
     */
    private function __construct(private array $tables, private array $queries = [], private array $roles = []) {}

    public static function fromJson(?string $json): self
    {
        if ($json === null) {
            return new self([]);
        }

        try {
            // Objects stay objects here, so "{}" and "[]" can be told apart.
            $decoded = json_decode($json, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw InvalidAppManifest::because(BuilderContract::appConfigFile().' is not valid JSON: '.$exception->getMessage().'.');
        }

        if (! $decoded instanceof stdClass) {
            throw InvalidAppManifest::because(BuilderContract::appConfigFile().' must be a JSON object.');
        }

        if (property_exists($decoded, 'collections')) {
            throw InvalidAppManifest::because('"collections" no longer exists: declare database tables under "tables" '
                .'and create them in db/migrations.');
        }

        // An empty list says "none" as well as an empty object does.
        $tables = ($decoded->tables ?? []) === [] ? new stdClass : $decoded->tables;

        if (! $tables instanceof stdClass) {
            throw InvalidAppManifest::because('"tables" must be an object keyed by table name.');
        }

        $roles = ($decoded->roles ?? []) === [] ? new stdClass : $decoded->roles;

        if (! $roles instanceof stdClass) {
            throw InvalidAppManifest::because('"roles" must be an object keyed by role name, with a description each.');
        }

        $roles = self::parseRoles(self::toArrayOf($roles));

        return new self(self::parseTables(self::toArrayOf($tables), $roles), roles: $roles);
    }

    /**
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
        $roles = self::parseRoles(is_array($stored['roles'] ?? null) ? $stored['roles'] : []);

        return new self(self::parseTables($tables, $roles), array_map(CompiledQueryData::fromArray(...), $queries), $roles);
    }

    /**
     * @param  array<string, CompiledQueryData>  $queries
     */
    public function withQueries(array $queries): self
    {
        return new self($this->tables, $queries, $this->roles);
    }

    /**
     * @return array<string, string> the roles the app declares, name => description (admin is not among them)
     */
    public function roles(): array
    {
        return $this->roles;
    }

    /**
     * @return list<string> admin, then the roles the app declares in order
     */
    public function roleNames(): array
    {
        return [self::ADMIN_ROLE, ...array_keys($this->roles)];
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roleNames(), true);
    }

    /**
     * @throws InvalidAppManifest when a table has an access the project's kind does not allow
     */
    public function checkedFor(ProjectKind $kind): self
    {
        $allowed = array_map(
            fn (TableAccess $access): string => "\"{$access->value}\"",
            array_values(array_filter(TableAccess::cases(), $kind->allowsTableAccess(...))),
        );

        foreach ($this->tables as $name => $rules) {
            if (! $kind->allowsTableAccess($rules->access)) {
                throw InvalidAppManifest::because("Table \"{$name}\" is \"{$rules->access->value}\", and a {$kind->value} only allows "
                    .implode(' or ', $allowed).' tables.');
            }
        }

        return $this;
    }

    public function table(string $table): ?AppTableRulesData
    {
        return $this->tables[$table] ?? null;
    }

    /**
     * @return array<string, AppTableRulesData>
     */
    public function tables(): array
    {
        return $this->tables;
    }

    /**
     * Keys the table rules read from an assignment's scope (scope.<key>): the only ones a scope may limit.
     *
     * @return list<string>
     */
    public function scopeKeys(): array
    {
        $keys = [];

        foreach ($this->tables as $rules) {
            foreach ([...$rules->managedBy, ...$rules->viewedBy] as $entry) {
                foreach ($entry->match as $source) {
                    if (str_starts_with($source, 'scope.')) {
                        $keys[] = substr($source, 6);
                    }
                }
            }
        }

        $keys = array_values(array_unique($keys));
        sort($keys);

        return $keys;
    }

    /**
     * @return list<string>
     */
    public function tableNames(): array
    {
        return array_keys($this->tables);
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
     * @return array{tables: array<string, array<string, mixed>>, queries: array<string, array{sql: string, params: list<string>}>, roles: array<string, string>}
     */
    public function toArray(): array
    {
        return [
            'tables' => array_map(fn (AppTableRulesData $rules): array => $rules->toArray(), $this->tables),
            'queries' => array_map(fn (CompiledQueryData $query): array => $query->toArray(), $this->queries),
            'roles' => $this->roles,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function toArrayOf(stdClass $object): array
    {
        /** @var array<string, mixed> */
        return json_decode((string) json_encode($object), true);
    }

    /**
     * @param  array<array-key, mixed>  $roles
     * @return array<string, string>
     */
    private static function parseRoles(array $roles): array
    {
        if ($roles !== [] && array_is_list($roles)) {
            throw InvalidAppManifest::because('"roles" must be an object keyed by role name, with a description each.');
        }

        if (count($roles) > self::MAX_ROLES) {
            throw InvalidAppManifest::because('An app may declare at most '.self::MAX_ROLES.' roles.');
        }

        $parsed = [];

        foreach ($roles as $name => $description) {
            $name = (string) $name;

            if ($name === self::ADMIN_ROLE) {
                throw InvalidAppManifest::because('"admin" is built in: every app has it and the project owner holds it. Do not declare it.');
            }

            if (! AppSchemaRules::isValidName($name) || mb_strlen($name) > self::MAX_ROLE_NAME) {
                throw InvalidAppManifest::because("Invalid role name \"{$name}\": use up to ".self::MAX_ROLE_NAME.' lowercase letters, digits and underscores, starting with a letter.');
            }

            if (! is_string($description) || trim($description) === '' || mb_strlen($description) > self::MAX_ROLE_DESCRIPTION) {
                throw InvalidAppManifest::because("Role \"{$name}\" needs a description of up to ".self::MAX_ROLE_DESCRIPTION.' characters: who holds it and what for.');
            }

            $parsed[$name] = trim($description);
        }

        return $parsed;
    }

    /**
     * @param  array<array-key, mixed>  $tables
     * @param  array<string, string>  $roles  the roles the app declares
     * @return array<string, AppTableRulesData>
     */
    private static function parseTables(array $tables, array $roles): array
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

            /** @var array<string, mixed> $definition */
            $parsed[$name] = self::parseRules($name, $access, $definition, $roles);
        }

        return $parsed;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, string>  $roles
     */
    private static function parseRules(string $table, TableAccess $access, array $definition, array $roles): AppTableRulesData
    {
        $managers = self::parseEntries($table, 'managedBy', $definition, $roles);
        $viewers = self::parseEntries($table, 'viewedBy', $definition, $roles);
        $managerColumns = $definition['managerColumns'] ?? [];

        if (! is_array($managerColumns) || ! array_is_list($managerColumns)) {
            throw InvalidAppManifest::because("Table \"{$table}\": \"managerColumns\" must be a list of column names.");
        }

        if ($managers !== [] && $access === TableAccess::ReadOnly) {
            throw InvalidAppManifest::because("Table \"{$table}\": a \"read-only\" table cannot be managed: its rows come from the migrations.");
        }

        if ($managers !== [] && $access === TableAccess::Shared && $managerColumns === []) {
            throw InvalidAppManifest::because("Table \"{$table}\": a \"shared\" table already lets everyone change every row; with \"managedBy\" it needs \"managerColumns\", the columns only the role writes.");
        }

        if ($managerColumns !== [] && $managers === []) {
            throw InvalidAppManifest::because("Table \"{$table}\" has \"managerColumns\" but no \"managedBy\": say which role writes them.");
        }

        if ($viewers !== [] && $access !== TableAccess::PerUser) {
            throw InvalidAppManifest::because("Table \"{$table}\": \"viewedBy\" only works on \"per-user\" tables; everyone already reads the rows of the others.");
        }

        foreach ($managerColumns as $column) {
            if (! is_string($column) || ! AppSchemaRules::isValidName($column)) {
                throw InvalidAppManifest::because("Table \"{$table}\": Invalid column name \"".(is_string($column) ? $column : json_encode($column)).'" in "managerColumns".');
            }

            if (AppSchemaRules::isPlatformColumn($column)) {
                throw InvalidAppManifest::because("Table \"{$table}\": \"{$column}\" is filled by the platform and cannot be in \"managerColumns\".");
            }
        }

        /** @var list<string> $managerColumns */
        return new AppTableRulesData($access, $managers, array_values(array_unique($managerColumns)), $viewers);
    }

    /**
     * managedBy or viewedBy: a role name, or a list of role names and {"role", "match"} entries.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, string>  $roles
     * @return list<AppTableManagerData>
     */
    private static function parseEntries(string $table, string $key, array $definition, array $roles): array
    {
        $entries = $definition[$key] ?? [];
        $entries = is_string($entries) ? [$entries] : $entries;

        if (! is_array($entries) || ! array_is_list($entries)) {
            throw InvalidAppManifest::because("Table \"{$table}\": \"{$key}\" must be a role name or a list of role names and {\"role\", \"match\"} entries.");
        }

        $parsed = array_map(fn (mixed $entry): AppTableManagerData => self::parseEntry($table, $key, $entry, $roles), $entries);

        return array_values(array_unique($parsed, SORT_REGULAR));
    }

    /**
     * @param  array<string, string>  $roles
     */
    private static function parseEntry(string $table, string $key, mixed $entry, array $roles): AppTableManagerData
    {
        $entry = is_string($entry) ? ['role' => $entry] : $entry;

        if (! is_array($entry) || array_diff(array_keys($entry), ['role', 'match']) !== [] || $entry === []) {
            throw InvalidAppManifest::because("Table \"{$table}\": each \"{$key}\" entry needs \"role\", \"match\" or both.");
        }

        $role = $entry['role'] ?? null;

        if ($role !== null && (! is_string($role) || ($role !== self::ADMIN_ROLE && ! array_key_exists($role, $roles)))) {
            throw InvalidAppManifest::because("Table \"{$table}\": \"{$key}\" names \"".(is_string($role) ? $role : json_encode($role)).'", a role the app does not declare under "roles".');
        }

        $match = $entry['match'] ?? [];

        if (! is_array($match) || (array_key_exists('match', $entry) && $match === [])) {
            throw InvalidAppManifest::because("Table \"{$table}\": \"match\" needs at least one column, mapped to \"user.<field>\" or \"scope.<key>\".");
        }

        foreach ($match as $column => $source) {
            $column = (string) $column;

            if (! AppSchemaRules::isValidName($column)) {
                throw InvalidAppManifest::because("Table \"{$table}\": Invalid column name \"{$column}\" in \"match\".");
            }

            if (AppSchemaRules::isPlatformColumn($column)) {
                throw InvalidAppManifest::because("Table \"{$table}\": \"{$column}\" is filled by the platform and cannot be in \"match\".");
            }

            if (! is_string($source) || preg_match('/^(user|scope)\.([A-Za-z][A-Za-z0-9_]*)$/', $source, $parts) !== 1) {
                throw InvalidAppManifest::because("Table \"{$table}\": \"match\" maps \"{$column}\" to ".json_encode($source).'; use "user.<field>" or "scope.<key>".');
            }

            if ($parts[1] === 'user' && ! array_key_exists($parts[2], User::APP_PROFILE)) {
                throw InvalidAppManifest::because("Table \"{$table}\": \"{$source}\" is not in the profile; use user.".implode(', user.', array_keys(User::APP_PROFILE)).'.');
            }

            if ($parts[1] === 'scope' && $role === null) {
                throw InvalidAppManifest::because("Table \"{$table}\": \"{$source}\" needs a \"role\": the scope comes from the role's assignment.");
            }
        }

        /** @var array<string, string> $match */
        return new AppTableManagerData($role, $match);
    }
}
