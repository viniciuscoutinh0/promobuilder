<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Enums\TableAccess;
use App\Models\User;

/**
 * How a table of app.config.json is reached: its access, the roles that manage it and the columns
 * only they write (ADR 0013). Managing a per-user table also means reading and changing every row;
 * a shared table already lets everyone do that, so there it only reserves columns.
 */
final readonly class AppTableRulesData
{
    /**
     * @param  list<AppTableManagerData>  $managedBy
     * @param  list<string>  $managerColumns
     */
    public function __construct(
        public TableAccess $access,
        public array $managedBy = [],
        public array $managerColumns = [],
    ) {}

    /**
     * Columns some condition of managedBy reads: set when the row is filed, changed later only by
     * whoever manages every row, so nobody moves a row into or out of a manager's reach.
     *
     * @return list<string>
     */
    public function matchedColumns(): array
    {
        return array_values(array_unique(array_merge([], ...array_map(fn (AppTableManagerData $manager): array => array_keys($manager->match), $this->managedBy))));
    }

    /**
     * The rows this person manages, from the roles they hold here (role => the scopes of its
     * assignments, null for none) and their profile. A value the person lacks never matches.
     *
     * @param  array<string, list<array<string, string>|null>>  $grants
     */
    public function managementFor(array $grants, User $user): AppRowManagementData
    {
        $conditions = [];

        foreach ($this->managedBy as $manager) {
            if ($manager->role !== null && ! array_key_exists($manager->role, $grants)) {
                continue;
            }

            if ($manager->isUnconditional()) {
                return new AppRowManagementData(everyRow: true);
            }

            foreach ($manager->role === null ? [null] : $grants[$manager->role] as $scope) {
                $condition = $manager->conditionFor($user, $scope);

                if ($condition !== null) {
                    $conditions[] = $condition;
                }
            }
        }

        return new AppRowManagementData(conditions: array_values(array_unique($conditions, SORT_REGULAR)));
    }

    /**
     * @return array{access: string, managedBy?: list<string|array<string, mixed>>, managerColumns?: list<string>}
     */
    public function toArray(): array
    {
        return array_filter(
            [
                'access' => $this->access->value,
                'managedBy' => array_map(fn (AppTableManagerData $manager): string|array => $manager->toArray(), $this->managedBy),
                'managerColumns' => $this->managerColumns,
            ],
            fn (string|array $value): bool => $value !== [],
        );
    }
}
