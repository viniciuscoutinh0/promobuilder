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
    /**
     * Runs right after the source is saved, in the same transaction: it acts only when that save
     * turned "Requer permissão" on.
     */
    public function handle(Dataset|NamedQuery $source): void
    {
        if (! $source->is_restricted || ! $source->wasChanged('is_restricted')) {
            return;
        }

        $owners = $source->projectUses()->join('projects', 'projects.id', '=', 'project_data_sources.project_id')
            ->whereNull('projects.deleted_at')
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
