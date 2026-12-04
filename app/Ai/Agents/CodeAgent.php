<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Interview\Interview;
use App\Ai\Skills\PlatformSkills;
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
use App\Models\AgentSkill;
use App\Models\Project;
use App\Queries\AppData\AppSchemaSummaryQuery;
use App\Queries\Feedback\RecentDownvotesQuery;
use App\Queries\Files\ProjectFilesQuery;
use App\Queries\HouseData\ProjectDataCatalogQuery;
use App\Queries\Skills\ProjectSkillsQuery;
use App\Services\Builder\BuilderClient;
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
            'spec' => in_array('SPEC.md', $paths, true)
                ? Str::limit(trim($this->workspace->readFile($this->project, 'SPEC.md')), self::MAX_SPEC_CHARS)
                : null,
            'design' => in_array('DESIGN.md', $paths, true)
                ? Str::limit(trim($this->workspace->readFile($this->project, 'DESIGN.md')), self::MAX_DESIGN_CHARS)
                : null,
        ])->render();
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

    public function tools(): iterable
    {
        $interview = $this->interview->allowed ? [new AskQuestions($this->interview)] : [];

        // Planning mode decides what to build: it reads the code and writes SPEC.md, nothing else.
        if ($this->interview->planning) {
            return [
                ...$interview,
                new ListFiles($this->project, $this->workspace),
                new ReadFile($this->project, $this->workspace),
                new ReadUpload($this->project),
                new SearchUploads($this->project),
                new WriteFile($this->project, $this->workspace, onlyPath: 'SPEC.md'),
                new LoadSkill(app(PlatformSkills::class), $this->catalogSkills()->merge($this->requestSkills)->unique('id')),
            ];
        }

        return [
            ...$interview,
            new ListFiles($this->project, $this->workspace),
            new ReadFile($this->project, $this->workspace),
            new ReadUpload($this->project),
            new SearchUploads($this->project),
            new ImportSpreadsheet($this->project, $this->workspace),
            new CopyUploadToApp($this->project, $this->workspace),
            new WriteFile($this->project, $this->workspace),
            new DeleteFile($this->project, $this->workspace),
            new LoadSkill(app(PlatformSkills::class), $this->catalogSkills()->merge($this->requestSkills)->unique('id')),
            new RunChecks($this->project, $this->workspace, app(BuilderClient::class)),
        ];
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
