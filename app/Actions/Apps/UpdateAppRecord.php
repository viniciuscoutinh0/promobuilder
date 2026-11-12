<?php

declare(strict_types=1);

namespace App\Actions\Apps;

use App\Data\Apps\AppCollectionData;
use App\Exceptions\Apps\AppRecordNotFound;
use App\Exceptions\Apps\AppRecordTooLarge;
use App\Models\AppRecord;
use Illuminate\Support\Facades\DB;

final readonly class UpdateAppRecord
{
    /**
     * Merges the given top-level fields into the record (a field set to null stays, as null).
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(AppCollectionData $collection, string $id, array $data): AppRecord
    {
        return DB::transaction(function () use ($collection, $id, $data): AppRecord {
            $record = AppRecord::query()->inCollection($collection)->whereKey($id)->lockForUpdate()->first()
                ?? throw AppRecordNotFound::withId($collection->name, $id);

            $merged = [...$record->data, ...CreateAppRecord::withoutReserved($data)];
            $limit = (int) config('promobuilder.apps.max_record_bytes');

            // The request checked the patch; repeated patches must not grow a record past the cap.
            if (strlen((string) json_encode($merged)) > $limit) {
                throw AppRecordTooLarge::exceeds($limit);
            }

            $record->update(['data' => $merged]);

            return $record;
        });
    }
}
