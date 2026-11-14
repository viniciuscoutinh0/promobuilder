<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Enums\AppAccess;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Who may open the published app. Owner and editors always may; the lists apply to "restricted".
 */
final readonly class UpdateAppAccess
{
    /**
     * @param  list<int>  $userIds
     * @param  list<int>  $groupIds
     */
    public function handle(Project $project, AppAccess $access, array $userIds, array $groupIds): void
    {
        DB::transaction(function () use ($project, $access, $userIds, $groupIds): void {
            $project->update(['app_access' => $access]);
            $project->appUsers()->sync($userIds);
            $project->appGroups()->sync($groupIds);
        });
    }
}
