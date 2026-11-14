<?php

declare(strict_types=1);

namespace App\Actions\Apps;

use App\Data\Apps\AppTableData;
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
        if (! $table->access->allowsWrites()) {
            throw AppTableReadOnly::named($table->name);
        }

        if ($data === []) {
            return $this->store->find($table, $id) ?? throw AppRowNotFound::in($table->name, $id);
        }

        return $this->store->update($table, $id, $data) ?? throw AppRowNotFound::in($table->name, $id);
    }
}
