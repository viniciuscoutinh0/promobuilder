<?php

declare(strict_types=1);

namespace App\Data\Builder;

final readonly class CheckResultData
{
    /**
     * @param  list<CheckStepData>  $steps
     */
    public function __construct(
        public bool $passed,
        public array $steps,
    ) {}

    /**
     * @param  array{ok?: mixed, steps?: mixed}  $payload
     */
    public static function fromResponse(array $payload): self
    {
        $steps = [];
        foreach (is_array($payload['steps'] ?? null) ? $payload['steps'] : [] as $step) {
            if (is_array($step) && is_string($step['name'] ?? null)) {
                $steps[] = new CheckStepData(
                    $step['name'],
                    ($step['ok'] ?? false) === true,
                    is_string($step['output'] ?? null) ? $step['output'] : '',
                );
            }
        }

        return new self(($payload['ok'] ?? false) === true && $steps !== [], $steps);
    }
}
