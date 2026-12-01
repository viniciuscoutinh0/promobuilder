<?php

declare(strict_types=1);

namespace App\Actions\Apps;

use App\Data\Apps\AppTableData;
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
        if (! $table->access->allowsWrites()) {
            throw AppTableReadOnly::named($table->name);
        }

        return $this->store->insert($table, $data);
    }
}
