<?php

declare(strict_types=1);

namespace App\Actions\Admin\HouseData;

use App\Enums\GrantStatus;
use App\Models\DataGrant;
use App\Models\Dataset;
use App\Models\NamedQuery;

/**
 * When an admin restricts a free source, the projects that had added it keep it: each owner gets an
 * approval, so a published app does not break (ADR 0020).
 */
final readonly class ApproveProjectUses
{
    public function handle(Dataset|NamedQuery $source): void
    {
        $owners = $source->projectUses()->join('projects', 'projects.id', '=', 'project_data_sources.project_id')
            ->distinct()
            ->pluck('projects.owner_id');

        foreach ($owners as $ownerId) {
            DataGrant::query()->updateOrCreate(
                ['user_id' => $ownerId, 'grantable_type' => $source->getMorphClass(), 'grantable_id' => $source->id],
                ['status' => GrantStatus::Approved, 'decided_by' => null, 'decided_at' => now()],
            );
        }

        // The approvals replace the uses: a later revoke must not be undone by turning the source free again.
        $source->projectUses()->delete();
    }
}
