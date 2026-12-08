<?php

declare(strict_types=1);

namespace App\Actions\Apps;

use App\Data\Apps\AppTableData;
use App\Exceptions\Apps\AppRowNotFound;
use App\Exceptions\Apps\AppTableReadOnly;
use App\Services\AppData\AppTableStore;

final readonly class DeleteAppRow
{
    public function __construct(private AppTableStore $store) {}

    public function handle(AppTableData $table, int $id): void
    {
        if (! $table->rules->access->allowsWrites()) {
            throw AppTableReadOnly::named($table->name);
        }

        if (! $this->store->delete($table, $id)) {
            throw AppRowNotFound::in($table->name, $id);
        }
    }
}
