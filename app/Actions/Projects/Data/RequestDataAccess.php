<?php

declare(strict_types=1);

namespace App\Actions\Projects\Data;

use App\Enums\GrantStatus;
use App\Exceptions\HouseData\DataSourceUnavailable;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Models\ProjectDataGrant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The project owner asks to use a dataset or named query; an admin decides (DecideDataGrant).
 */
final readonly class RequestDataAccess
{
    public function handle(Project $project, User $requester, Dataset|NamedQuery $source, string $reason): ProjectDataGrant
    {
        if (! $source->is_active || ! $source->connection()->where('is_active', true)->exists()) {
            throw DataSourceUnavailable::inactive($source);
        }

        return DB::transaction(function () use ($project, $requester, $source, $reason): ProjectDataGrant {
            // Serializes the first request too: there is no grant row to lock yet.
            Project::query()->whereKey($project->id)->lockForUpdate()->first(['id']);

            $grant = ProjectDataGrant::query()
                ->where('project_id', $project->id)
                ->where('grantable_type', $source->getMorphClass())
                ->where('grantable_id', $source->id)
                ->lockForUpdate()
                ->first();

            if ($grant?->status === GrantStatus::Approved) {
                return $grant;
            }

            $grant ??= new ProjectDataGrant(['project_id' => $project->id, 'grantable_type' => $source->getMorphClass(), 'grantable_id' => $source->id]);
            $grant->fill([
                'status' => GrantStatus::Pending,
                'reason' => $reason,
                'requested_by' => $requester->id,
                'decided_by' => null,
                'decided_at' => null,
            ])->save();

            return $grant;
        });
    }
}
