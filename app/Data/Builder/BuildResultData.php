<?php

declare(strict_types=1);

namespace App\Data\Builder;

use App\Enums\BuildFailure;

final readonly class BuildResultData
{
    public function __construct(
        public bool $succeeded,
        public string $log,
        /** Why the build failed; null when it succeeded. */
        public ?BuildFailure $failure = null,
        /** Raw app.config.json of the commit, null when the project has none. */
        public ?string $appConfig = null,
        /** @var array<string, string> db/migrations: file name => SQL */
        public array $migrations = [],
        /** @var array<string, string> db/queries: file name => SQL */
        public array $queries = [],
        /** @var array<string, string> emails/: file name (.html or .json) => contents */
        public array $emails = [],
        /** @var array<string, string> routines/: file name => contents */
        public array $routines = [],
        /** @var array{queries: list<string>, datasets: list<string>} company data the project's code names */
        public array $dataSources = ['queries' => [], 'datasets' => []],
    ) {}

    /**
     * @param  array{ok?: mixed, failure?: mixed, log?: mixed, appConfig?: mixed, db?: mixed, emails?: mixed, routines?: mixed, dataSources?: mixed}  $payload
     */
    public static function fromResponse(array $payload): self
    {
        $succeeded = ($payload['ok'] ?? false) === true;

        return new self(
            succeeded: $succeeded,
            log: is_string($payload['log'] ?? null) ? $payload['log'] : '',
            // A failure the platform does not know is never handed to the agent to repair.
            failure: $succeeded ? null : (BuildFailure::tryFrom(is_string($payload['failure'] ?? null) ? $payload['failure'] : '') ?? BuildFailure::Internal),
            appConfig: is_string($payload['appConfig'] ?? null) ? $payload['appConfig'] : null,
            migrations: self::files($payload['db']['migrations'] ?? null),
            queries: self::files($payload['db']['queries'] ?? null),
            emails: self::files($payload['emails'] ?? null),
            routines: self::files($payload['routines'] ?? null),
            dataSources: ['queries' => self::names($payload['dataSources']['queries'] ?? null), 'datasets' => self::names($payload['dataSources']['datasets'] ?? null)],
        );
    }

    /**
     * @return list<string>
     */
    private static function names(mixed $names): array
    {
        return is_array($names) ? array_values(array_filter($names, is_string(...))) : [];
    }

    /**
     * @return array<string, string>
     */
    private static function files(mixed $files): array
    {
        if (! is_array($files)) {
            return [];
        }

        return array_filter($files, fn (mixed $contents, mixed $name): bool => is_string($name) && is_string($contents), ARRAY_FILTER_USE_BOTH);
    }
}
