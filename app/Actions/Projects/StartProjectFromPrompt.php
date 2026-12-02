<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Actions\Chat\EnsureDailyQuota;
use App\Actions\Chat\SendMessage;
use App\Actions\Files\ExtractProjectFile;
use App\Actions\Files\StoreProjectUploads;
use App\Data\Projects\StartedProjectData;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * The new project screen: one request creates the project, names it after the request and sends
 * the request to the agent (docs/design.md, "Layout inspirado no Lovable").
 */
final readonly class StartProjectFromPrompt
{
    public function __construct(
        private EnsureDailyQuota $ensureDailyQuota,
        private CreateProject $createProject,
        private NameProjectFromPrompt $nameProject,
        private SendMessage $sendMessage,
        private StoreProjectUploads $storeUploads,
        private ExtractProjectFile $extractProjectFile,
    ) {}

    /**
     * @param  list<UploadedFile>  $uploads  files attached on the new project screen
     *
     * @throws DailyQuotaExceeded when the quota is spent: checked first, so no empty project is left behind
     */
    public function handle(User $owner, string $prompt, bool $planMode, array $uploads = []): StartedProjectData
    {
        $this->ensureDailyQuota->handle($owner);

        $project = $this->createProject->handle($owner, $this->nameProject->handle($prompt));
        $stored = $this->storeUploads->handle($project, $owner, $uploads);

        // The first request runs right away and must see the text of its attachments; the queued
        // extraction then finds each file read and stops.
        foreach ($stored->files as $file) {
            $this->extractProjectFile->handle($file);
        }

        try {
            $this->sendMessage->handle($project, $owner, $prompt, planMode: $planMode, attachments: $stored->ids());
        } catch (DailyQuotaExceeded) {
            // Spent by another tab in the meantime: the project exists, the request did not run.
            return new StartedProjectData($project, queued: false, refusals: $stored->refusals);
        }

        return new StartedProjectData($project, queued: true, refusals: $stored->refusals);
    }
}
