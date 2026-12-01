<?php

declare(strict_types=1);

namespace App\Data\Builder;

final readonly class BuildResultData
{
    public function __construct(
        public bool $succeeded,
        public string $log,
        /** Raw app.config.json of the commit, null when the project has none. */
        public ?string $appConfig = null,
        /** @var array<string, string> db/migrations: file name => SQL */
        public array $migrations = [],
        /** @var array<string, string> db/queries: file name => SQL */
        public array $queries = [],
    ) {}

    /**
     * @param  array{ok?: mixed, log?: mixed, appConfig?: mixed, db?: mixed}  $payload
     */
    public static function fromResponse(array $payload): self
    {
        return new self(
            succeeded: ($payload['ok'] ?? false) === true,
            log: is_string($payload['log'] ?? null) ? $payload['log'] : '',
            appConfig: is_string($payload['appConfig'] ?? null) ? $payload['appConfig'] : null,
            migrations: self::files($payload['db']['migrations'] ?? null),
            queries: self::files($payload['db']['queries'] ?? null),
        );
    }

    /**
     * @return array<string, string>
     */
    private static function files(mixed $files): array
    {
        if (! is_array($files)) {
            return [];
        }

        return array_filter($files, fn (mixed $sql, mixed $name): bool => is_string($name) && is_string($sql), ARRAY_FILTER_USE_BOTH);
    }
}
