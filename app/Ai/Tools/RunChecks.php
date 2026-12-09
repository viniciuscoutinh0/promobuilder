<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\MapsToolErrors;
use App\Data\Builder\CheckStepData;
use App\Exceptions\Agent\ToolFailed;
use App\Exceptions\Builder\BuilderException;
use App\Exceptions\Builder\ChecksBusy;
use App\Exceptions\Workspace\WorkspaceException;
use App\Models\Project;
use App\Services\Builder\BuilderClient;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

/**
 * Runs the project's type check, tests and lint on the files as they are now, edits not
 * committed yet included, so the agent can work test first (docs/design.md, 8e).
 */
final readonly class RunChecks implements AgentTool
{
    use MapsToolErrors;

    public const string NAME = 'run_checks';

    /**
     * What the agent reads back: enough for the failures, small enough for its context.
     */
    private const int MAX_OUTPUT = 4000;

    public function __construct(
        private Project $project,
        private ProjectWorkspace $workspace,
        private BuilderClient $builder,
    ) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function activityLabel(array $arguments): string
    {
        return 'Rodando os testes';
    }

    public function description(): string
    {
        return 'Run the type check (tsc), the tests (vitest) and the lint (oxlint) on the current files. Use it to see a new test fail, then pass, and before you finish.';
    }

    private function run(Request $request): string
    {
        try {
            $result = $this->builder->check($this->project->public_id, $this->workspace->snapshot($this->project), $this->project->kind);
        } catch (ChecksBusy) {
            throw ToolFailed::because('the checker is busy with another project. Try again in a moment.');
        } catch (BuilderException|WorkspaceException $exception) {
            throw ToolFailed::because('the checks could not run ('.$exception->getMessage().').');
        }

        if ($result->passed) {
            $tests = collect($result->steps)->first(fn (CheckStepData $step): bool => $step->name === 'tests');

            return $this->fit("All checks passed (typecheck, tests, lint).\n\n".trim((string) $tests?->output));
        }

        $failed = array_values(array_filter($result->steps, fn (CheckStepData $step): bool => ! $step->passed));
        $share = intdiv(self::MAX_OUTPUT - 200, max(1, count($failed)));
        $sections = array_map(
            // The end of each output holds the failures and the summary.
            fn (CheckStepData $step): string => "## {$step->name}\n".$this->tail(trim($step->output), $share),
            $failed,
        );

        return $this->fit('Checks failed: '.implode(', ', array_map(fn (CheckStepData $step): string => $step->name, $failed))."\n\n".implode("\n\n", $sections));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    /**
     * Byte limits cut with mb_strcut: test output is full of multibyte characters, and half a
     * character makes the whole request to the model invalid JSON.
     */
    private function tail(string $text, int $length): string
    {
        return strlen($text) <= $length ? $text : '[...] '.mb_strcut($text, strlen($text) - $length, $length, 'UTF-8');
    }

    private function fit(string $text): string
    {
        return strlen($text) <= self::MAX_OUTPUT ? $text : mb_strcut($text, 0, self::MAX_OUTPUT, 'UTF-8');
    }
}
