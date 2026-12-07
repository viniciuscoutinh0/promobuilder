<?php

declare(strict_types=1);

namespace App\Data\Admin;

use App\Enums\TurnKind;
use App\Enums\TurnSort;
use Illuminate\Support\Arr;

/**
 * The filters of the admin's chat analysis. Null means "all".
 */
final readonly class ChatTurnFiltersData
{
    /** The filters as the page keeps them in its URL, before anything is chosen. */
    public const array DEFAULTS = ['days' => '30', 'user' => '', 'project' => '', 'model' => '', 'skill' => '', 'kind' => '', 'problems' => false, 'sort' => TurnSort::Recent->value];

    /** Kept when the filters are cleared: they frame the list instead of narrowing it. */
    private const array FRAMING = ['days', 'sort'];

    public function __construct(
        public ?int $days = null,
        public ?int $userId = null,
        public ?int $projectId = null,
        public ?string $model = null,
        public ?int $skillId = null,
        public ?TurnKind $kind = null,
        public bool $onlyProblems = false,
        public TurnSort $sort = TurnSort::Recent,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public static function cleared(array $filters): array
    {
        return [...self::DEFAULTS, ...Arr::only($filters, self::FRAMING)];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public static function activeCount(array $filters): int
    {
        return count(array_filter(
            Arr::except(self::DEFAULTS, self::FRAMING),
            fn (mixed $default, string $key): bool => ($filters[$key] ?? $default) != $default,
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * @param  array<string, mixed>  $filters  The URL filters, as strings (see DEFAULTS).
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
