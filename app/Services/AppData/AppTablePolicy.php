<?php

declare(strict_types=1);

namespace App\Services\AppData;

use App\Data\Apps\AppRowReachData;
use App\Data\Apps\AppTableManagerData;
use App\Data\Apps\AppTableRulesData;
use App\Enums\TableAccess;
use App\Models\User;
use Closure;

/**
 * What one person may do with the rows of one table (ADR 0013): which rows they read, change and
 * delete, as SQL filters, and which columns they may not write. The person's roles are resolved
 * only when the table has rules that name them.
 */
final class AppTablePolicy
{
    private ?AppRowReachData $managed = null;

    private ?AppRowReachData $read = null;

    /**
     * @param  Closure(): array<string, list<array<string, string>|null>>  $grants  role => scopes the person holds
     */
    public function __construct(
        private readonly AppTableRulesData $rules,
        /** Null: an anonymous visitor, who owns no row and matches no condition. */
        private readonly ?User $user,
        private readonly Closure $grants,
    ) {}

    /**
     * @return array{0: string, 1: list<mixed>}|null null: every row
     */
    public function readFilter(): ?array
    {
        return $this->perUser() && ! $this->read()->everyRow ? $this->ownOr($this->read()) : null;
    }

    /**
     * @return array{0: string, 1: list<mixed>}|null null: every row
     */
    public function writeFilter(): ?array
    {
        return $this->perUser() && ! $this->managed()->everyRow ? $this->ownOr($this->managed()) : null;
    }

    /**
     * Managing is never deleting someone else's row in a per-user table; in a managed shared table only
     * the creator or a manager of every row deletes, so nobody erases a decision they could not make.
     *
     * @return array{0: string, 1: list<mixed>}|null null: every row
     */
    public function deleteFilter(): ?array
    {
        $own = ['"owner_id" = ?', [$this->user?->id]];

        if ($this->perUser()) {
            return $own;
        }

        return $this->rules->isManaged() && ! $this->managed()->everyRow ? $own : null;
    }

    /**
     * The rows the person manages through a condition: never their own, so nobody approves what they filed.
     *
     * @return array{0: string, 1: list<mixed>}|null null: none
     */
    public function managedRowsFilter(): ?array
    {
        return $this->conditionsFilter($this->managed());
    }

    /**
     * @return array{0: string, 1: list<mixed>}|null null: no condition
     */
    private function conditionsFilter(AppRowReachData $reach): ?array
    {
        if ($reach->conditions === []) {
            return null;
        }

        $clauses = [];
        $bindings = [];

        foreach ($reach->conditions as $condition) {
            // Emails and departments are typed in many ways.
            $clauses[] = '('.implode(' AND ', array_map(fn (string $column): string => 'lower('.AppSchemaRules::quote($column).') = lower(?)', array_keys($condition))).')';
            array_push($bindings, ...array_values($condition));
        }

        return ['(('.implode(' OR ', $clauses).') AND "owner_id" IS NOT ?)', [...$bindings, $this->user?->id]];
    }

    /**
     * @return list<string>
     */
    public function lockedOnCreate(): array
    {
        return $this->managed()->everyRow ? [] : $this->rules->managerColumns;
    }

    /**
     * The manager columns, and the matched columns unless the person manages every row: nobody moves
     * a row into or out of someone's reach.
     *
     * @return list<string>
     */
    public function lockedOnUpdate(): array
    {
        return $this->managed()->everyRow ? [] : array_values(array_unique([...$this->rules->managerColumns, ...$this->rules->matchedColumns()]));
    }

    /**
     * What stays locked in a row the person manages through a condition: only the matched columns.
     *
     * @return list<string>
     */
    public function lockedOnManagedRow(): array
    {
        return $this->managed()->everyRow ? [] : $this->rules->matchedColumns();
    }

    private function perUser(): bool
    {
        return $this->rules->access === TableAccess::PerUser;
    }

    /**
     * @return array{0: string, 1: list<mixed>}
     */
    private function ownOr(AppRowReachData $reach): array
    {
        // "owner_id" = NULL matches nothing: an anonymous visitor owns no row, not even the ones they filed.
        $others = $this->conditionsFilter($reach);

        return $others === null ? ['"owner_id" = ?', [$this->user?->id]] : ["(\"owner_id\" = ? OR {$others[0]})", [$this->user?->id, ...$others[1]]];
    }

    private function managed(): AppRowReachData
    {
        return $this->managed ??= $this->reach($this->rules->managedBy);
    }

    private function read(): AppRowReachData
    {
        return $this->read ??= $this->reach([...$this->rules->managedBy, ...$this->rules->viewedBy]);
    }

    /**
     * Other people's rows these entries reach for the person, through the roles they hold here and
     * their profile. A value the person lacks never matches.
     *
     * @param  list<AppTableManagerData>  $entries
     */
    private function reach(array $entries): AppRowReachData
    {
        if ($entries === []) {
            return new AppRowReachData;
        }

        $grants = ($this->grants)();
        $conditions = [];

        foreach ($entries as $entry) {
            if ($entry->role !== null && ! array_key_exists($entry->role, $grants)) {
                continue;
            }

            if ($entry->match === []) {
                return new AppRowReachData(everyRow: true);
            }

            foreach ($entry->role === null ? [null] : $grants[$entry->role] as $scope) {
                $condition = $this->user === null ? null : $entry->conditionFor($this->user, $scope);

                if ($condition !== null) {
                    $conditions[] = $condition;
                }
            }
        }

        return new AppRowReachData(conditions: array_values(array_unique($conditions, SORT_REGULAR)));
    }
}
