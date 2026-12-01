<?php

declare(strict_types=1);

use App\Ai\Agents\CodeAgent;
use App\Events\GenerationUpdated;
use App\Events\VersionUpdated;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Responses\Data\ToolCall;

beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/promobuilder-evals-'.uniqid();
    config()->set('promobuilder.workspaces_path', $this->root.'/workspaces');
    config()->set('promobuilder.evals.cases_path', $this->root.'/cases');
    config()->set('promobuilder.evals.reports_path', $this->root.'/reports');
    config()->set('promobuilder.evals.user_email', 'evals@promobuilder.test');
    config()->set('services.builder.url', 'http://builder.test');
    Event::fake([GenerationUpdated::class, VersionUpdated::class]);
    Http::fake([
        'builder.test/build' => Http::response(['ok' => true, 'log' => '']),
        'builder.test/check' => Http::response(['ok' => true, 'steps' => [['name' => 'tests', 'ok' => true, 'output' => '']]]),
    ]);
    File::ensureDirectoryExists($this->root.'/cases');
    File::put($this->root.'/cases/01-produtos.yaml', "name: Produtos\nprompts: [Crie um cadastro de produtos]\nexpect:\n  contains: [Produtos]\n");
    File::put($this->root.'/cases/02-estoque.yaml', "name: Estoque\nprompts: [Crie um controle de estoque]\n");
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

it('does nothing unless the person confirms the token spend', function (): void {
    $this->artisan('promobuilder:eval')
        ->expectsConfirmation('Rodar 2 casos com o modelo real? Isso gasta tokens.', 'no')
        ->assertFailed();

    expect(Project::query()->count())->toBe(0);
});

it('runs the chosen cases as the eval user and saves a report', function (): void {
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/pages/Produtos.tsx', 'content' => 'export default () => "Produtos";']),
        'Pronto.',
    ]);

    $this->artisan('promobuilder:eval --case=01-produtos --force')
        ->expectsOutputToContain('01-produtos')
        ->expectsOutputToContain('1/1 casos passaram')
        ->assertSuccessful();

    $user = User::query()->where('email', 'evals@promobuilder.test')->sole();
    $reports = File::files($this->root.'/reports');
    $report = json_decode(File::get($reports[0]->getPathname()), true);
    expect(Project::query()->sole()->owner_id)->toBe($user->id)
        ->and($user->daily_token_limit)->toBeGreaterThan(10_000_000)
        ->and($reports)->toHaveCount(1)
        ->and($report['models']['code'])->toBe(config('promobuilder.models.code'))
        ->and($report['results'])->toHaveCount(1)
        ->and($report['results'][0]['slug'])->toBe('01-produtos')
        ->and($report['results'][0]['passed'])->toBeTrue()
        ->and($report['totals']['passed'])->toBe(1)
        ->and($report['totals']['steps'])->toBe(2)
        ->and($report['totals']['tool_calls'])->toBe(1)
        ->and($report['totals']['tool_calls_per_step'])->toBe(0.5)
        ->and($report['totals']['input_tokens_per_step'])->toBe(intdiv($report['totals']['input_tokens'], 2));
});

it('reuses the eval user across runs', function (): void {
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/a.ts', 'content' => '1']), 'a',
        new ToolCall('call_2', 'write_file', ['path' => 'src/b.ts', 'content' => '2']), 'b',
    ]);

    $this->artisan('promobuilder:eval --case=02-estoque --force')->assertSuccessful();
    $this->artisan('promobuilder:eval --case=02-estoque --force')->assertSuccessful();

    expect(User::query()->where('email', 'evals@promobuilder.test')->count())->toBe(1);
});

it('compares the totals with the previous report', function (): void {
    File::ensureDirectoryExists($this->root.'/reports');
    File::put($this->root.'/reports/20261101-000000.json', json_encode([
        'ran_at' => '2026-11-01T00:00:00Z',
        'models' => ['code' => 'old', 'smart' => 'old'],
        'results' => [],
        'totals' => ['cases' => 1, 'passed' => 0, 'pass_rate' => 0.0, 'first_try_rate' => 0.0, 'autofix_attempts' => 2, 'type_error_builds' => 1, 'input_tokens' => 10, 'output_tokens' => 5, 'seconds' => 60.0],
    ]));
    CodeAgent::fake([new ToolCall('call_1', 'write_file', ['path' => 'src/a.ts', 'content' => '1']), 'a']);

    $this->artisan('promobuilder:eval --case=02-estoque --force')
        ->expectsOutputToContain('Comparado com 20261101-000000.json')
        ->assertSuccessful();
});

it('fails with the reason when a case file is invalid', function (): void {
    File::put($this->root.'/cases/03-quebrado.yaml', "name: Quebrado\n");

    $this->artisan('promobuilder:eval --force')
        ->expectsOutputToContain('03-quebrado')
        ->assertFailed();

    expect(Project::query()->count())->toBe(0);
});

it('stops the run when the provider refuses, keeping a report of the cases already run', function (): void {
    $calls = 0;
    CodeAgent::fake(function () use (&$calls) {
        $calls++;
        if ($calls > 2) {
            throw new InsufficientCreditsException('You have no credits remaining.');
        }

        return $calls === 1 ? new ToolCall('call_1', 'write_file', ['path' => 'src/pages/Produtos.tsx', 'content' => 'Produtos']) : 'Pronto.';
    });

    $this->artisan('promobuilder:eval --force')
        ->expectsOutputToContain('no credits')
        ->assertFailed();

    $report = json_decode(File::get(File::files($this->root.'/reports')[0]->getPathname()), true);
    expect(array_column($report['results'], 'slug'))->toBe(['01-produtos'])
        ->and(Project::query()->count())->toBe(2);
});
