<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Actions\Chat\SendMessage;
use App\Actions\Files\ExtractProjectFile;
use App\Actions\Files\StoreProjectUploads;
use App\Actions\Nakanos\EnsureNakanos;
use App\Actions\Skills\ResolveMessageSkills;
use App\Data\Chat\ChatRequestData;
use App\Data\Projects\StartedProjectData;
use App\Enums\ProjectKind;
use App\Exceptions\Chat\NakanosExhausted;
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
        private EnsureNakanos $ensureNakanos,
        private CreateProject $createProject,
        private NameProjectFromPrompt $nameProject,
        private SendMessage $sendMessage,
        private StoreProjectUploads $storeUploads,
        private ExtractProjectFile $extractProjectFile,
        private ResolveMessageSkills $resolveSkills,
    ) {}

    /**
     * @param  list<UploadedFile>  $uploads  files attached on the new project screen
     * @param  list<int>  $skills  catalog skills tagged on the first request (ADR 0008)
     *
     * @throws NakanosExhausted when the person has no nakanos: checked first, so no empty project is left behind
     */
    public function handle(User $owner, string $prompt, bool $planMode, array $uploads = [], array $skills = [], ProjectKind $kind = ProjectKind::App): StartedProjectData
    {
        $this->ensureNakanos->handle($owner);
        // Checked before anything is created, so a refused skill leaves no empty project behind.
        $skills = $this->resolveSkills->handle($owner, $skills);

        $project = $this->createProject->handle($owner, $this->nameProject->handle($prompt), $kind);
        $stored = $this->storeUploads->handle($project, $owner, $uploads);

        // The first request runs right away and must see the text of its attachments; the queued
        // extraction then finds each file read and stops.
        foreach ($stored->files as $file) {
            $this->extractProjectFile->handle($file);
        }

        try {
            $this->sendMessage->handle($project, $owner, ChatRequestData::typed($prompt, $planMode, $stored->ids(), $skills));
        } catch (NakanosExhausted $exception) {
            // Spent by another tab in the meantime: the project exists, the request did not run.
            return new StartedProjectData($project, queued: false, refusals: $stored->refusals, notQueuedNotice: $exception->notice());
        }

        return new StartedProjectData($project, queued: true, refusals: $stored->refusals);
    }
}
