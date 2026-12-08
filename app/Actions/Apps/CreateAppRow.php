<?php

declare(strict_types=1);

namespace App\Actions\Apps;

use App\Data\Apps\AppTableData;
use App\Exceptions\Apps\AppForbidden;
use App\Exceptions\Apps\AppTableReadOnly;
use App\Services\AppData\AppTableStore;

final readonly class CreateAppRow
{
    public function __construct(private AppTableStore $store) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function handle(AppTableData $table, array $data): array
    {
        if (! $table->rules->access->allowsWrites()) {
            throw AppTableReadOnly::named($table->name);
        }

        $locked = array_values(array_intersect(array_keys($data), $table->policy->lockedOnCreate()));

        if ($locked !== []) {
            throw AppForbidden::managerColumns($table->name, $locked);
        }

        return $this->store->insert($table, $data);
    }
}
