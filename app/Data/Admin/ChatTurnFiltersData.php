<?php

declare(strict_types=1);

namespace App\Data\Admin;

use App\Enums\TurnKind;
use App\Enums\TurnSort;

/**
 * The filters of the admin's chat analysis. Null means "all".
 */
final readonly class ChatTurnFiltersData
{
    public function __construct(
        public ?int $days = 30,
        public ?int $userId = null,
        public ?int $projectId = null,
        public ?string $model = null,
        public ?int $skillId = null,
        public ?TurnKind $kind = null,
        public bool $onlyProblems = false,
        public TurnSort $sort = TurnSort::Recent,
    ) {}

    /**
     * @param  array<string, mixed>  $filters  The component's URL filters, as strings.
     */
    public static function fromFilters(array $filters): self
    {
        $int = fn (string $key): ?int => is_numeric($filters[$key] ?? null) && (int) $filters[$key] > 0 ? (int) $filters[$key] : null;

        return new self(
            days: $int('days'),
            userId: $int('user'),
            projectId: $int('project'),
            model: filled($filters['model'] ?? null) ? (string) $filters['model'] : null,
            skillId: $int('skill'),
            kind: TurnKind::tryFrom((string) ($filters['kind'] ?? '')),
            onlyProblems: filter_var($filters['problems'] ?? false, FILTER_VALIDATE_BOOL),
            sort: TurnSort::tryFrom((string) ($filters['sort'] ?? '')) ?? TurnSort::Recent,
        );
    }
}
