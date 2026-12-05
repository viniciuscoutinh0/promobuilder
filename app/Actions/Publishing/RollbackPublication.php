<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

use App\Actions\Projects\LockProject;
use App\Exceptions\Publishing\NothingToRollBack;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\User;
use App\Queries\Publishing\RollbackTargetQuery;
use Illuminate\Support\Facades\DB;

/**
 * One click back to the version published before the one in production.
 */
final readonly class RollbackPublication
{
    public function __construct(
        private LockProject $lockProject,
        private RollbackTargetQuery $target,
        private PublishVersion $publish,
    ) {}

    /**
     * @param  list<string>  $confirmedDrops
     */
    public function handle(Project $project, User $user, array $confirmedDrops = []): Deployment
    {
        // A publish between reading the target and writing it would be lost: hold the lock across both.
        return DB::transaction(function () use ($project, $user, $confirmedDrops): Deployment {
            $this->lockProject->handle($project);

            $version = $this->target->handle($project) ?? throw NothingToRollBack::noEarlierVersion();

            return $this->publish->handle($version, $user, $confirmedDrops);
        });
    }
}
