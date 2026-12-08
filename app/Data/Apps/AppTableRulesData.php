<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Enums\TableAccess;
use App\Models\User;

/**
 * A table of app.config.json: its access, who manages it (and the columns only they write) and,
 * for per-user tables, who only views it (ADR 0013). AppTablePolicy applies them to one person.
 */
final readonly class AppTableRulesData
{
    /**
     * @param  list<AppTableManagerData>  $managedBy
     * @param  list<string>  $managerColumns
     * @param  list<AppTableManagerData>  $viewedBy  who reads every row, or the rows they match, of a per-user table and changes none
     */
    public function __construct(
        public TableAccess $access,
        public array $managedBy = [],
        public array $managerColumns = [],
        public array $viewedBy = [],
    ) {}

    /**
     * Columns some condition of managedBy or viewedBy reads.
     *
     * @return list<string>
     */
    public function matchedColumns(): array
    {
        return array_values(array_unique(array_merge([], ...array_map(fn (AppTableManagerData $entry): array => array_keys($entry->match), [...$this->managedBy, ...$this->viewedBy]))));
    }

    /**
     * Other people's rows these entries reach for the person: the roles they hold here (role => the
     * scopes of its assignments, null for none) and their profile. A value the person lacks never matches.
     *
     * @param  list<AppTableManagerData>  $entries
     * @param  array<string, list<array<string, string>|null>>  $grants
     */
    public function reach(array $entries, array $grants, User $user): AppRowReachData
    {
        $conditions = [];

        foreach ($entries as $entry) {
            if ($entry->role !== null && ! array_key_exists($entry->role, $grants)) {
                continue;
            }

            if ($entry->match === []) {
                return new AppRowReachData(everyRow: true);
            }

            foreach ($entry->role === null ? [null] : $grants[$entry->role] as $scope) {
                $condition = $entry->conditionFor($user, $scope);

                if ($condition !== null) {
                    $conditions[] = $condition;
                }
            }
        }

        return new AppRowReachData(conditions: array_values(array_unique($conditions, SORT_REGULAR)));
    }

    /**
     * @return array{access: string, managedBy?: list<string|array<string, mixed>>, viewedBy?: list<string|array<string, mixed>>, managerColumns?: list<string>}
     */
    public function toArray(): array
    {
        return array_filter(
            [
                'access' => $this->access->value,
                'managedBy' => array_map(fn (AppTableManagerData $manager): string|array => $manager->toArray(), $this->managedBy),
                'viewedBy' => array_map(fn (AppTableManagerData $viewer): string|array => $viewer->toArray(), $this->viewedBy),
                'managerColumns' => $this->managerColumns,
            ],
            fn (string|array $value): bool => $value !== [],
        );
    }
}
