<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Interview\Interview;
use App\Ai\Skills\PlatformSkills;
use App\Ai\Tools\AgentTool;
use App\Ai\Tools\AskQuestions;
use App\Ai\Tools\CopyUploadToApp;
use App\Ai\Tools\DeleteFile;
use App\Ai\Tools\ImportSpreadsheet;
use App\Ai\Tools\ListFiles;
use App\Ai\Tools\LoadSkill;
use App\Ai\Tools\ReadFile;
use App\Ai\Tools\ReadUpload;
use App\Ai\Tools\RunChecks;
use App\Ai\Tools\SearchUploads;
use App\Ai\Tools\WriteFile;
use App\Enums\PlatformSkill;
use App\Models\AgentSkill;
use App\Models\Project;
use App\Queries\AppData\AppSchemaSummaryQuery;
use App\Queries\Feedback\RecentDownvotesQuery;
use App\Queries\Files\ProjectFilesQuery;
use App\Queries\HouseData\ProjectDataCatalogQuery;
use App\Queries\Skills\ProjectSkillsQuery;
use App\Services\Builder\BuilderClient;
use App\Services\Workspace\ProjectSpec;
use App\Services\Workspace\ProjectWorkspace;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Middleware\Stop;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Promptable;
use Laravel\Ai\Responses\Data\TextUsage;

/**
 * Edits a project's React source code through file tools.
 */
#[Provider('openai')]
#[MaxSteps(60)]
#[Timeout(180)]
final class CodeAgent implements Agent, Conversational, HasMiddleware, HasTools
{
    use Promptable;

    /**
     * @param  list<Message>  $history
     * @param  Collection<int, AgentSkill>  $requestSkills
     */
    public function __construct(
        private readonly Project $project,
        private readonly ProjectWorkspace $workspace,
        private readonly array $history = [],
        private readonly Interview $interview = new Interview(allowed: false),
        /** Catalog skills tagged on this request: their bodies are in the prompt, their references load on demand. */
        private readonly Collection $requestSkills = new Collection,
    ) {
        $this->completedUsage = new TextUsage;
    }

    /**
     * Token usage of the steps finished so far. The stream reports usage only at its end, so this
     * is what a stopped answer spent (docs/design.md, "Cancelar respostas e aprovar a spec").
     */
    private TextUsage $completedUsage;

    /** @var Collection<int, AgentSkill>|null */
    private ?Collection $catalogSkills = null;

    public function completedUsage(): TextUsage
    {
        return $this->completedUsage;
    }

    /**
     * DESIGN.md is read into the instructions up to this size; the rest is cut.
     */
    private const int MAX_DESIGN_CHARS = 6000;

    /**
     * SPEC.md is read into the instructions up to this size; the rest is cut.
     */
    private const int MAX_SPEC_CHARS = 12000;

    public function instructions(): string
    {
        $paths = $this->workspace->listFiles($this->project);
        $files = implode("\n", $paths);
        $knowledge = trim((string) $this->project->knowledge);

        $catalog = app(ProjectDataCatalogQuery::class)->handle($this->project);

        return view('ai.code-agent', [
            'projectName' => $this->project->name,
            'files' => $files,
            'knowledge' => $knowledge,
            'datasets' => $catalog['datasets'],
            'queries' => $catalog['queries'],
            'appDatabase' => app(AppSchemaSummaryQuery::class)->handle($this->project),
            'uploads' => app(ProjectFilesQuery::class)->handle($this->project),
            'downvotes' => app(RecentDownvotesQuery::class)->handle($this->project),
            'skills' => app(PlatformSkills::class)->all(),
            'catalogSkills' => $this->catalogSkills(),
            'canAsk' => $this->interview->allowed,
            'planning' => $this->interview->planning,
            'round' => $this->interview->round,
            'maxRounds' => Interview::MAX_ROUNDS,
            'maxQuestions' => Interview::MAX_QUESTIONS,
            // Names the instructions mention: a renamed tool or skill changes them too.
            'askQuestions' => AskQuestions::NAME,
            'loadSkill' => LoadSkill::NAME,
            'runChecks' => RunChecks::NAME,
            'readUpload' => ReadUpload::NAME,
            'searchUploads' => SearchUploads::NAME,
            'importSpreadsheet' => ImportSpreadsheet::NAME,
            'copyUploadToApp' => CopyUploadToApp::NAME,
            'planningSkill' => PlatformSkill::Planning->value,
            'designSkill' => PlatformSkill::DesignSystem->value,
            'testingSkill' => PlatformSkill::Testing->value,
            'sqliteSkill' => PlatformSkill::SqliteData->value,
            'datasetsSkill' => PlatformSkill::CompanyDatasets->value,
            'spec' => $this->excerpt(app(ProjectSpec::class)->read($this->project), self::MAX_SPEC_CHARS),
            'design' => $this->excerpt($this->workspace->readIfExists($this->project, 'DESIGN.md'), self::MAX_DESIGN_CHARS),
        ])->render();
    }

    private function excerpt(?string $contents, int $limit): ?string
    {
        return $contents === null ? null : Str::limit(trim($contents), $limit);
    }

    /**
     * @return list<Message>
     */
    public function messages(): iterable
    {
        return $this->history;
    }

    /**
     * A round of questions ends the run: the answers arrive as the next request (ADR 0005).
     */
    public function middleware(): array
    {
        return [
            Stop::when(fn (): bool => $this->interview->asked()),
            fn (PendingStep $step, Closure $next): StepResult => $next($step)->then(function (StepResponse $response): void {
                $this->completedUsage = $this->completedUsage->add($response->usage);
            }),
        ];
    }

    /**
     * @return list<AgentTool>
     */
    public function tools(): iterable
    {
        $reading = [
            ...($this->interview->allowed ? [new AskQuestions($this->interview)] : []),
            new ListFiles($this->project, $this->workspace),
            new ReadFile($this->project, $this->workspace),
            new ReadUpload($this->project),
            new SearchUploads($this->project),
            new LoadSkill(app(PlatformSkills::class), $this->catalogSkills()->merge($this->requestSkills)->unique('id')),
        ];

        // Planning mode decides what to build: it reads the code and writes SPEC.md, nothing else.
        if ($this->interview->planning) {
            return [...$reading, new WriteFile($this->project, $this->workspace, onlyPath: ProjectSpec::PATH)];
        }

        return [
            ...$reading,
            new ImportSpreadsheet($this->project, $this->workspace),
            new CopyUploadToApp($this->project, $this->workspace),
            new WriteFile($this->project, $this->workspace),
            new DeleteFile($this->project, $this->workspace),
            new RunChecks($this->project, $this->workspace, app(BuilderClient::class)),
        ];
    }

    /**
     * What the chat shows while a call of one of this run's tools runs.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function activityLabel(string $tool, array $arguments): string
    {
        foreach ($this->tools() as $candidate) {
            if ($candidate->name() === $tool) {
                return $candidate->activityLabel($arguments);
            }
        }

        return AgentTool::READING_FILES;
    }

    /**
     * Catalog skills turned on in the project (ADR 0008), read once per run.
     *
     * @return Collection<int, AgentSkill>
     */
    private function catalogSkills(): Collection
    {
        return $this->catalogSkills ??= app(ProjectSkillsQuery::class)->handle($this->project);
    }
}
