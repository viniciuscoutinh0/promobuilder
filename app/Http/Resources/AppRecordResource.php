<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AppRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A record as the SDK sees it: the app's fields plus id, ownerId, createdAt and updatedAt.
 *
 * @mixin AppRecord
 */
final class AppRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...$this->data,
            'id' => $this->id,
            'ownerId' => $this->owner_id,
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
