<?php

declare(strict_types=1);

namespace App\Queries\Apps;

use App\Data\Apps\AppCollectionData;
use App\Models\AppRecord;

final readonly class FindAppRecordQuery
{
    public function handle(AppCollectionData $collection, string $id): ?AppRecord
    {
        return AppRecord::query()->inCollection($collection)->whereKey($id)->first();
    }
}
