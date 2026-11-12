<?php

declare(strict_types=1);

namespace App\Actions\Apps;

use App\Data\Apps\AppCollectionData;
use App\Exceptions\Apps\AppCollectionFull;
use App\Models\AppRecord;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

final readonly class CreateAppRecord
{
    /**
     * Fields the platform fills in every record returned by the API: never stored inside data.
     */
    public const array RESERVED_FIELDS = ['id', 'createdAt', 'updatedAt', 'ownerId'];

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(AppCollectionData $collection, array $data): AppRecord
    {
        $limit = (int) config('promobuilder.apps.max_records_per_collection');

        return DB::transaction(function () use ($collection, $data, $limit): AppRecord {
            // Serializes creates per project, so parallel requests cannot overshoot the cap.
            Project::query()->whereKey($collection->projectId)->lockForUpdate()->first(['id']);

            // Per-user collections cap each owner, so one user cannot lock the others out.
            $count = AppRecord::query()->inCollection($collection)->count();

            if ($count >= $limit) {
                throw AppCollectionFull::reached($collection->name, $limit);
            }

            return AppRecord::query()->create([
                'project_id' => $collection->projectId,
                'environment' => $collection->environment,
                'collection' => $collection->name,
                'owner_id' => $collection->userId,
                'data' => self::withoutReserved($data),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withoutReserved(array $data): array
    {
        return array_diff_key($data, array_flip(self::RESERVED_FIELDS));
    }
}
