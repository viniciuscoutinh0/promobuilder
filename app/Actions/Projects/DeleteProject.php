<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Actions\Chat\EnsureProjectIdle;
use App\Actions\Publishing\UnpublishApp;
use App\Exceptions\Chat\GenerationInProgress;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Takes the project offline and off every screen of its people. Only a soft delete: its chat, costs,
 * emails and files stay, and the admin's reports keep counting them.
 */
final readonly class DeleteProject
{
    public function __construct(
        private EnsureProjectIdle $ensureProjectIdle,
        private UnpublishApp $unpublish,
    ) {}

    /**
     * @throws GenerationInProgress While the agent is answering.
     */
    public function handle(Project $project, User $user): Project
    {
        return DB::transaction(function () use ($project, $user): Project {
            $this->ensureProjectIdle->handle($project);
            $this->unpublish->handle($project, $user);
            $project->delete();

            return $project;
        });
    }
}
