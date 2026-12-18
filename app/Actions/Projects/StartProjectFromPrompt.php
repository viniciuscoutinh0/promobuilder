<?php

declare(strict_types=1);

namespace App\Actions\Projects;

use App\Actions\Chat\SendMessage;
use App\Actions\Files\ExtractProjectFile;
use App\Actions\Files\StoreProjectUploads;
use App\Actions\Nakanos\EnsureNakanos;
use App\Actions\Projects\Data\AddProjectDataSource;
use App\Actions\Skills\ResolveMessageSkills;
use App\Data\Chat\ChatRequestData;
use App\Data\Projects\StartedProjectData;
use App\Enums\ProjectKind;
use App\Exceptions\Chat\NakanosExhausted;
use App\Exceptions\HouseData\HouseDataException;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\Project;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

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
        private AddProjectDataSource $addDataSource,
    ) {}

    /**
     * @param  list<UploadedFile>  $uploads  files attached on the new project screen
     * @param  list<int>  $skills  catalog skills tagged on the first request (ADR 0008)
     * @param  list<Dataset|NamedQuery>  $dataSources  free company data tagged on the new project screen (ADR 0020)
     * @param  Project|null  $sourceApp  the app a new deck reads its data from (ADR 0025)
     *
     * @throws NakanosExhausted when the person has no nakanos: checked first, so no empty project is left behind
     * @throws AuthorizationException when the source is no app the person edits, or the new project no deck
     */
    public function handle(User $owner, ProjectKind $kind, string $prompt, bool $planMode, array $uploads = [], array $skills = [], array $dataSources = [], ?Project $sourceApp = null): StartedProjectData
    {
        if ($sourceApp !== null && ($kind !== ProjectKind::Deck || $sourceApp->kind !== ProjectKind::App)) {
            throw new AuthorizationException('Only a deck is made from an app.');
        }

        if ($sourceApp !== null) {
            Gate::forUser($owner)->authorize('update', $sourceApp);
        }

        $this->ensureNakanos->handle($owner);
        // Checked before anything is created, so a refused skill leaves no empty project behind.
        $skills = $this->resolveSkills->handle($owner, $skills);

        $project = $this->createProject->handle($owner, $this->nameProject->handle($prompt), $kind, $sourceApp);
        $stored = $this->storeUploads->handle($project, $owner, $uploads);
        // Added before the first request, so the agent sees their schema in its first answer.
        $refusals = [...$stored->refusals, ...$this->addDataSources($project, $dataSources)];

        // The first request runs right away and must see the text of its attachments; the queued
        // extraction then finds each file read and stops.
        foreach ($stored->files as $file) {
            $this->extractProjectFile->handle($file);
        }

        try {
            $this->sendMessage->handle($project, $owner, ChatRequestData::typed($prompt, $planMode, $stored->ids(), $skills));
        } catch (NakanosExhausted $exception) {
            // Spent by another tab in the meantime: the project exists, the request did not run.
            return new StartedProjectData($project, queued: false, refusals: $refusals, notQueuedNotice: $exception->notice());
        }

        return new StartedProjectData($project, queued: true, refusals: $refusals);
    }

    /**
     * @param  list<Dataset|NamedQuery>  $sources
     * @return list<string> one notice per source no longer free, active or there
     */
    private function addDataSources(Project $project, array $sources): array
    {
        $refusals = [];

        foreach ($sources as $source) {
            try {
                $this->addDataSource->handle($project, $source);
            } catch (HouseDataException) {
                $refusals[] = "{$source->label} não pôde entrar no projeto.";
            }
        }

        return $refusals;
    }
}
