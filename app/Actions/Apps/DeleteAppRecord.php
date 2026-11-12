<?php

declare(strict_types=1);

namespace App\Actions\Apps;

use App\Data\Apps\AppCollectionData;
use App\Exceptions\Apps\AppRecordNotFound;
use App\Models\AppRecord;

final readonly class DeleteAppRecord
{
    public function handle(AppCollectionData $collection, string $id): void
    {
        $deleted = AppRecord::query()->inCollection($collection)->whereKey($id)->delete();

        if ($deleted === 0) {
            throw AppRecordNotFound::withId($collection->name, $id);
        }
    }
}
