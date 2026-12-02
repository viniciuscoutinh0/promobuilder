<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Actions\Chat\EnsureDailyQuota;
use App\Actions\Chat\SendMessage;
use App\Actions\Files\ExtractProjectFile;
use App\Actions\Files\StoreProjectFile;
use App\Data\Projects\StartedProjectData;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Exceptions\Files\FilesException;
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
        private StoreProjectFile $storeProjectFile,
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
        [$attachments, $skipped] = $this->keep($project, $owner, $uploads);

        try {
            $this->sendMessage->handle($project, $owner, $prompt, planMode: $planMode, attachments: $attachments);
        } catch (DailyQuotaExceeded) {
            // Spent by another tab in the meantime: the project exists, the request did not run.
            return new StartedProjectData($project, queued: false, skippedFiles: $skipped);
        }

        return new StartedProjectData($project, queued: true, skippedFiles: $skipped);
    }

    /**
     * Keeps the attachments as project files and reads them now: the first request runs right away
     * and must see their text (the queued extraction then finds nothing left to do).
     *
     * @param  list<UploadedFile>  $uploads
     * @return array{0: list<int>, 1: list<string>} ids kept, names refused
     */
    private function keep(Project $project, User $owner, array $uploads): array
    {
        $kept = [];
        $skipped = [];

        foreach ($uploads as $upload) {
            try {
                $file = $this->storeProjectFile->handle($project, $owner, $upload);
            } catch (FilesException) {
                $skipped[] = $upload->getClientOriginalName();

                continue;
            }

            $this->extractProjectFile->handle($file);
            $kept[] = $file->id;
        }

        return [$kept, $skipped];
    }
}
