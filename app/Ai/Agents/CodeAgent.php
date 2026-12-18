<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Interview\Interview;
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
use App\Data\Chat\InterviewData;
use App\Data\Skills\SkillMarkdownData;
use App\Enums\AppAccess;
use App\Enums\AppEnvironment;
use App\Enums\HostKind;
use App\Enums\PlatformSkill;
use App\Models\AgentSkill;
use App\Models\Project;
use App\Models\User;
use App\Queries\AppData\AppSchemaSummaryQuery;
use App\Queries\Feedback\RecentDownvotesQuery;
use App\Queries\Files\ProjectFilesQuery;
use App\Queries\HouseData\ProjectDataCatalogQuery;
use App\Queries\Skills\ProjectSkillsQuery;
use App\Services\Builder\BuilderClient;
use App\Services\Skills\PlatformSkills;
use App\Services\Workspace\ProjectSpec;
use App\Services\Workspace\ProjectWorkspace;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Laravel\Ai\Attributes\MaxSteps;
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
        private readonly array $history,
        private readonly Interview $interview,
        private readonly Collection $requestSkills,
        /** Who sent the request: the source app's schema is shown only to someone who opens the app. */
        private readonly User $requester,
    ) {}

    /** @var Collection<int, AgentSkill>|null */
    private ?Collection $catalogSkills = null;

    /** @var list<SkillMarkdownData>|null */
    private ?array $platformSkills = null;

    /** @var list<Closure(StepResponse): void> */
    private array $stepListeners = [];

    /**
     * Called with each model call as it ends, in the order of the stream.
     *
     * @param  Closure(StepResponse): void  $listener
     */
    public function onStep(Closure $listener): void
    {
        $this->stepListeners[] = $listener;
    }

    private const int MAX_DESIGN_CHARS = 6000;

    private const int MAX_SPEC_CHARS = 12000;

    private const int MAX_QUERY_SQL_CHARS = 2000;

    private const int MAX_QUERIES_SQL_CHARS = 12000;

    public function instructions(): string
    {
        $paths = $this->workspace->listFiles($this->project);
        $files = implode("\n", $paths);
        $knowledge = trim((string) $this->project->knowledge);

        $catalog = app(ProjectDataCatalogQuery::class)->handle($this->project);

        return view("ai.code-agent.{$this->project->kind->value}", [
            'projectName' => $this->project->name,
            'files' => $files,
            'knowledge' => $knowledge,
            'datasets' => $catalog['datasets'],
            'queries' => $catalog['queries'],
            'appDatabase' => app(AppSchemaSummaryQuery::class)->handle($this->project),
            'sourceApp' => $this->sourceApp(),
            'uploads' => app(ProjectFilesQuery::class)->handle($this->project),
            'downvotes' => app(RecentDownvotesQuery::class)->handle($this->project),
            'skills' => $this->platformSkills(),
            'emails' => $this->project->emailsEnabled(),
            'publicApp' => $this->project->app_access === AppAccess::Public,
            'catalogSkills' => $this->catalogSkills(),
            'canAsk' => $this->interview->policy->allowed,
            'planning' => $this->interview->policy->planning,
            'round' => $this->interview->policy->round,
            'maxRounds' => InterviewData::MAX_ROUNDS,
            'maxQuestions' => InterviewData::MAX_QUESTIONS,
            'askQuestions' => AskQuestions::NAME,
            'loadSkill' => LoadSkill::NAME,
            'runChecks' => RunChecks::NAME,
            'readUpload' => ReadUpload::NAME,
            'searchUploads' => SearchUploads::NAME,
            'importSpreadsheet' => ImportSpreadsheet::NAME,
            'copyUploadToApp' => CopyUploadToApp::NAME,
            'planningSkill' => PlatformSkill::Planning->value,
            'testingSkill' => PlatformSkill::Testing->value,
            'datasetsSkill' => PlatformSkill::CompanyDatasets->value,
            'spec' => $this->excerpt(app(ProjectSpec::class)->read($this->project), self::MAX_SPEC_CHARS),
            'design' => $this->excerpt($this->workspace->readIfExists($this->project, 'DESIGN.md'), self::MAX_DESIGN_CHARS),
        ])->render();
    }

    /**
     * The app a deck was made from, with its published schema (ADR 0025); null for any other project.
     * Someone on the deck who may not open the app gets only its name: never its tables.
     *
     * @return array{name: string, published: bool, readable: bool, querySql: array<string, string|null>, schema: array{tables: list<array{name: string, access: ?string, rows: int, columns: list<string>, indexes: list<string>}>, queries: array<string, list<string>>, sql: array<string, string>}}|null
     */
    private function sourceApp(): ?array
    {
        $app = $this->project->sourceApp()->first();

        if ($app === null) {
            return null;
        }

        $published = $app->published_version_id !== null;
        $readable = $this->requester->can(HostKind::App->ability(), $app);

        // An app taken down keeps its production tables: never list what the deck cannot read.
        $schema = $published && $readable ? app(AppSchemaSummaryQuery::class)->handle($app, AppEnvironment::Production) : ['tables' => [], 'queries' => [], 'sql' => []];

        return [
            'name' => $app->name,
            'published' => $published,
            'readable' => $readable,
            'schema' => $schema,
            // The SQL tells the columns a query returns, their units and which rows it counts.
            'querySql' => $this->withinBudget($schema['sql']),
        ];
    }

    /**
     * Each query's SQL, cut at MAX_QUERY_SQL_CHARS, until MAX_QUERIES_SQL_CHARS in all: the brief goes
     * with every step of the agent, so an app with many queries names the rest without their SQL (null).
     *
     * @param  array<string, string>  $sql
     * @return array<string, string|null>
     */
    private function withinBudget(array $sql): array
    {
        $left = self::MAX_QUERIES_SQL_CHARS;

        return array_map(function (string $text) use (&$left): ?string {
            $text = Str::limit($text, self::MAX_QUERY_SQL_CHARS);
            $left -= mb_strlen($text);

            return $left >= 0 ? $text : null;
        }, $sql);
    }

    /**
     * The platform skills of the project's kind. While the emails are off the agent never hears of
     * them: a screen it built could not send.
     *
     * @return list<SkillMarkdownData>
     */
    private function platformSkills(): array
    {
        return $this->platformSkills ??= array_values(array_filter(
            app(PlatformSkills::class)->forKind($this->project->kind),
            fn (SkillMarkdownData $skill): bool => $this->project->emailsEnabled() || $skill->name !== PlatformSkill::Email->value,
        ));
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
                foreach ($this->stepListeners as $listener) {
                    $listener($response);
                }
            }),
        ];
    }

    /**
     * @return list<AgentTool>
     */
    public function tools(): iterable
    {
        $reading = [
            ...($this->interview->policy->allowed ? [new AskQuestions($this->interview)] : []),
            new ListFiles($this->project, $this->workspace),
            new ReadFile($this->project, $this->workspace),
            new ReadUpload($this->project),
            new SearchUploads($this->project),
            new LoadSkill($this->platformSkills(), $this->catalogSkills()->merge($this->requestSkills)->unique('id')),
        ];

        if ($this->interview->policy->planning) {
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
