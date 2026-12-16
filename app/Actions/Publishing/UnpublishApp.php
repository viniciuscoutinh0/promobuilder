<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Actions\Projects\LockProject;
use App\Actions\Routines\SyncRoutineSchedules;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Takes the published app offline. The data of the production environment stays.
 * An app that is not published stays as it is.
 */
final readonly class UnpublishApp
{
    public function __construct(
        private LockProject $lockProject,
        private SyncRoutineSchedules $syncRoutines,
    ) {}

    public function handle(Project $project, User $user): void
    {
        DB::transaction(function () use ($project, $user): void {
            $locked = $this->lockProject->handle($project);

            if ($locked->published_version_id === null) {
                return;
            }

            $locked->update(['published_version_id' => null]);
            $this->syncRoutines->handle($locked);
            $locked->deployments()->create(['version_id' => null, 'published_by' => $user->id]);
        });
    }
}
