<?php

declare(strict_types=1);

namespace App\Data\Apps;

use App\Models\AppRecord;
use Illuminate\Support\Collection;

final readonly class AppRecordPageData
{
    /**
     * @param  Collection<int, AppRecord>  $records
     */
    public function __construct(
        public Collection $records,
        public int $page,
        public int $perPage,
        public bool $hasMore,
    ) {}
}
