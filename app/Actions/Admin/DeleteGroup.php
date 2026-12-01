<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Models\Group;

final readonly class DeleteGroup
{
    public function handle(Group $group): void
    {
        $group->delete();
    }
}
