<?php

declare(strict_types=1);

namespace App\Data\Admin;

use Carbon\CarbonInterface;

/**
 * A project of the admin's chat analysis, with the sums of the turns the filters keep. Cost in USD
 * of its priced answers; null when none has a price.
 */
final readonly class ChatProjectData
{
    public function __construct(
        public int $projectId,
        public string $name,
        public int $turns,
        public int $failed,
        public int $tokens,
        public ?float $cost,
        public int $nakanos,
        public CarbonInterface $lastTurnAt,
    ) {}
}
