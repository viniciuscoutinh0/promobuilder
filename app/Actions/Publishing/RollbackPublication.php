<?php

declare(strict_types=1);

namespace App\Actions\Publishing;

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
        private RollbackTargetQuery $target,
        private PublishVersion $publish,
    ) {}

    public function handle(Project $project, User $user, array $confirmedDrops = []): Deployment
    {
        // Lock the project row: a publish between reading the target and writing it would be lost.
        return DB::transaction(function () use ($project, $user, $confirmedDrops): Deployment {
            Project::query()->whereKey($project->id)->lockForUpdate()->first(['id']);

            $version = $this->target->handle($project) ?? throw NothingToRollBack::noEarlierVersion();

            return $this->publish->handle($version, $user, $confirmedDrops);
        });
    }
}
