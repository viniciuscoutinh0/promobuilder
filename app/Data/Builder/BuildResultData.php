<?php

declare(strict_types=1);

namespace App\Data\Builder;

final readonly class BuildResultData
{
    public function __construct(
        public bool $succeeded,
        public string $log,
    ) {}

    /**
     * @param  array{ok?: mixed, log?: mixed}  $payload
     */
    public static function fromResponse(array $payload): self
    {
        return new self(
            succeeded: ($payload['ok'] ?? false) === true,
            log: is_string($payload['log'] ?? null) ? $payload['log'] : '',
        );
    }
}
