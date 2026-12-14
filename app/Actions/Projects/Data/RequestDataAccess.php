<?php

declare(strict_types=1);

namespace App\Actions\Projects\Data;

use App\Enums\GrantStatus;
use App\Exceptions\HouseData\DataSourceAccessMismatch;
use App\Exceptions\HouseData\DataSourceUnavailable;
use App\Models\DataGrant;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A project owner asks for a restricted source; approved, it counts in all their projects (ADR 0020).
 */
final readonly class RequestDataAccess
{
    public function handle(User $owner, Dataset|NamedQuery $source, string $reason): DataGrant
    {
        if (! $source->isAvailable()) {
            throw DataSourceUnavailable::inactive($source);
        }

        if (! $source->is_restricted) {
            throw DataSourceAccessMismatch::needsNoRequest($source);
        }

        return DB::transaction(function () use ($owner, $source, $reason): DataGrant {
            // Serializes the first request too: there is no grant row to lock yet.
            User::query()->lockForUpdate()->find($owner->id);

            $grant = DataGrant::query()
                ->where('user_id', $owner->id)
                ->where('grantable_type', $source->getMorphClass())
                ->where('grantable_id', $source->id)
                ->lockForUpdate()
                ->first();

            if ($grant?->status === GrantStatus::Approved) {
                return $grant;
            }

            $grant ??= new DataGrant(['user_id' => $owner->id, 'grantable_type' => $source->getMorphClass(), 'grantable_id' => $source->id]);
            $grant->fill([
                'status' => GrantStatus::Pending,
                'reason' => $reason,
                'decided_by' => null,
                'decided_at' => null,
            ])->save();

            return $grant;
        });
    }
}
