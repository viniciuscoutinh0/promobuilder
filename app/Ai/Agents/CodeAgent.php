<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Tools\DeleteFile;
use App\Ai\Tools\ListFiles;
use App\Ai\Tools\ReadFile;
use App\Ai\Tools\WriteFile;
use App\Models\Project;
use App\Queries\AppData\AppSchemaSummaryQuery;
use App\Queries\Feedback\RecentDownvotesQuery;
use App\Queries\HouseData\ProjectDataCatalogQuery;
use App\Services\Workspace\ProjectWorkspace;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Attributes\Provider;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;

/**
 * Edits a project's React source code through file tools.
 */
#[Provider('openai')]
#[MaxSteps(40)]
#[Timeout(180)]
final class CodeAgent implements Agent, Conversational, HasTools
{
    use Promptable;

    /**
     * @param  list<Message>  $history
     */
    public function __construct(
        private readonly Project $project,
        private readonly ProjectWorkspace $workspace,
        private readonly array $history = [],
    ) {}

    public function instructions(): string
    {
        $files = implode("\n", $this->workspace->listFiles($this->project));
        $knowledge = trim((string) $this->project->knowledge);

        $catalog = app(ProjectDataCatalogQuery::class)->handle($this->project);

        return view('ai.code-agent', [
            'projectName' => $this->project->name,
            'files' => $files,
            'knowledge' => $knowledge,
            'datasets' => $catalog['datasets'],
            'queries' => $catalog['queries'],
            'appDatabase' => app(AppSchemaSummaryQuery::class)->handle($this->project),
            'downvotes' => app(RecentDownvotesQuery::class)->handle($this->project),
        ])->render();
    }

    /**
     * @return list<Message>
     */
    public function messages(): iterable
    {
        return $this->history;
    }

    public function tools(): iterable
    {
        return [
            new ListFiles($this->project, $this->workspace),
            new ReadFile($this->project, $this->workspace),
            new WriteFile($this->project, $this->workspace),
            new DeleteFile($this->project, $this->workspace),
        ];
    }
}
