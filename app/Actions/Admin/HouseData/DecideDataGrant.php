<?php

declare(strict_types=1);

namespace App\Actions\Admin\HouseData;

use App\Enums\GrantStatus;
use App\Exceptions\Admin\ActorIsNotAdmin;
use App\Models\ProjectDataGrant;
use App\Models\User;

final readonly class DecideDataGrant
{
    public function handle(ProjectDataGrant $grant, User $admin, bool $approve): ProjectDataGrant
    {
        // Re-read: the admin flag may have changed since the page loaded.
        if (! (bool) User::query()->whereKey($admin->id)->value('is_admin')) {
            throw ActorIsNotAdmin::for($admin);
        }

        $grant->update([
            'status' => $approve ? GrantStatus::Approved : GrantStatus::Rejected,
            'decided_by' => $admin->id,
            'decided_at' => now(),
        ]);

        return $grant;
    }
}
