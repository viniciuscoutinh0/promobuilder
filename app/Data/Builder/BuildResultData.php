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
    ) {}

    /**
     * @param  array{ok?: mixed, log?: mixed, appConfig?: mixed}  $payload
     */
    public static function fromResponse(array $payload): self
    {
        return new self(
            succeeded: ($payload['ok'] ?? false) === true,
            log: is_string($payload['log'] ?? null) ? $payload['log'] : '',
            appConfig: is_string($payload['appConfig'] ?? null) ? $payload['appConfig'] : null,
        );
    }
}
