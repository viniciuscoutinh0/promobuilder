<?php

declare(strict_types=1);

use App\Ai\Tools\RunChecks;
use App\Models\Project;
use App\Services\Builder\BuilderClient;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Tools\Request;

beforeEach(function (): void {
    $this->workspacesPath = sys_get_temp_dir().'/promobuilder-tests-'.uniqid();
    config()->set('promobuilder.workspaces_path', $this->workspacesPath);
    config()->set('services.builder.url', 'http://builder.test');
    $this->project = Project::factory()->create();
    $this->workspace = app(ProjectWorkspace::class);
    $this->head = $this->workspace->initialize($this->project);
    $this->tool = new RunChecks($this->project, $this->workspace, app(BuilderClient::class));
});

afterEach(function (): void {
    File::deleteDirectory($this->workspacesPath);
});

it('checks the current files, edits not committed yet included', function (): void {
    Http::fake(['builder.test/check' => Http::response(['ok' => true, 'steps' => [
        ['name' => 'typecheck', 'ok' => true, 'output' => ''],
        ['name' => 'tests', 'ok' => true, 'output' => 'Tests  3 passed (3)'],
        ['name' => 'lint', 'ok' => true, 'output' => ''],
    ]])]);
    $this->workspace->writeFile($this->project, 'src/lib/total.ts', 'export const total = 1;');

    $output = (string) $this->tool->handle(new Request([]));

    expect($this->tool->name())->toBe('run_checks')
        ->and($output)->toStartWith('All checks passed')
        ->and($output)->toContain('Tests  3 passed (3)');
    Http::assertSent(function (HttpRequest $request): bool {
        return $request['project'] === $this->project->public_id
            && $request['sha'] !== $this->head
            && in_array('src/lib/total.ts', $this->workspace->changedFiles($this->project, $this->head, $request['sha']), true);
    });
    expect($this->workspace->head($this->project))->toBe($this->head);
});

it('shows only the failing steps, cut to fit the context', function (): void {
    Http::fake(['builder.test/check' => Http::response(['ok' => false, 'steps' => [
        ['name' => 'typecheck', 'ok' => true, 'output' => ''],
        ['name' => 'tests', 'ok' => false, 'output' => str_repeat('x', 6000)."\nFAIL src/a.test.ts > soma"],
        ['name' => 'lint', 'ok' => false, 'output' => 'src/a.tsx:3:5: rules-of-hooks'],
    ]])]);

    $output = (string) $this->tool->handle(new Request([]));

    expect($output)->toStartWith('Checks failed: tests, lint')
        ->toContain('FAIL src/a.test.ts > soma')
        ->toContain('rules-of-hooks')
        ->not->toContain('## typecheck')
        ->and(strlen($output))->toBeLessThanOrEqual(4200);
});

it('answers with an error the agent can act on when the checker cannot run', function (): void {
    Http::fake(['builder.test/check' => Http::response(['ok' => false, 'busy' => true, 'steps' => []], 429)]);

    expect((string) $this->tool->handle(new Request([])))->toStartWith('Error:')->toContain('busy');
});

it('never cuts a character in half when it shortens the output', function (string $unit): void {
    Http::fake(['builder.test/check' => Http::response(['ok' => false, 'steps' => [
        ['name' => 'tests', 'ok' => false, 'output' => str_repeat($unit, 3000).'FAIL'],
        ['name' => 'lint', 'ok' => false, 'output' => str_repeat($unit, 3000)],
    ]])]);

    $output = (string) $this->tool->handle(new Request([]));

    expect(mb_check_encoding($output, 'UTF-8'))->toBeTrue()
        ->and(json_encode($output))->not->toBeFalse();
})->with(['éa', 'aé', '❯ab', '⎯', 'çãõ✓']);
