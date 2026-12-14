<?php

declare(strict_types=1);

namespace App\Actions\Admin\HouseData;

use App\Enums\GrantStatus;
use App\Models\DataGrant;
use App\Models\User;

final readonly class DecideDataGrant
{
    public function handle(DataGrant $grant, User $admin, bool $approve): DataGrant
    {
        $grant->update([
            'status' => $approve ? GrantStatus::Approved : GrantStatus::Rejected,
            'decided_by' => $admin->id,
            'decided_at' => now(),
        ]);

        return $grant;
    }
}
