<?php

declare(strict_types=1);

namespace App\Actions\Apps;

use App\Data\Apps\AppTableData;
use App\Exceptions\Apps\AppForbidden;
use App\Exceptions\Apps\AppRowNotFound;
use App\Exceptions\Apps\AppTableReadOnly;
use App\Services\AppData\AppTableStore;

final readonly class UpdateAppRow
{
    public function __construct(private AppTableStore $store) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function handle(AppTableData $table, int $id, array $data): array
    {
        if (! $table->rules->access->allowsWrites()) {
            throw AppTableReadOnly::named($table->name);
        }

        $data = $this->withoutUnchangedLockedColumns($table, $id, $data);
        $locked = array_values(array_intersect(array_keys($data), $table->policy->lockedOnUpdate(managesRow: false)));

        if ($locked !== [] && $this->store->managesRow($table, $id)) {
            $locked = array_values(array_intersect(array_keys($data), $table->policy->lockedOnUpdate(managesRow: true)));
        }

        if ($locked !== []) {
            throw AppForbidden::managerColumns($table->name, $locked);
        }

        if ($data === []) {
            return $this->store->find($table, $id) ?? throw AppRowNotFound::in($table->name, $id);
        }

        return $this->store->update($table, $id, $data) ?? throw AppRowNotFound::in($table->name, $id);
    }

    /**
     * A form that sends the whole row back repeats the manager columns as they are: that is no
     * write, so it is not refused.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withoutUnchangedLockedColumns(AppTableData $table, int $id, array $data): array
    {
        $locked = array_intersect(array_keys($data), $table->policy->lockedOnUpdate(managesRow: false));

        if ($locked === []) {
            return $data;
        }

        $stored = $this->store->find($table, $id, forWrite: true) ?? throw AppRowNotFound::in($table->name, $id);

        foreach ($locked as $column) {
            if ($this->store->sameValue($stored[$column] ?? null, $data[$column])) {
                unset($data[$column]);
            }
        }

        return $data;
    }
}
