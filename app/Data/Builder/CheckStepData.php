<?php

declare(strict_types=1);

namespace App\Data\Builder;

final readonly class CheckStepData
{
    public function __construct(
        /** typecheck, tests, lint, or packages when the commit asks for packages the platform lacks. */
        public string $name,
        public bool $passed,
        public string $output,
    ) {}
}
