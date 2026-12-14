<?php

declare(strict_types=1);

use App\Actions\Evals\RunEvalCase;
use App\Ai\Agents\CodeAgent;
use App\Data\Evals\EvalCaseData;
use App\Enums\MessageRole;
use App\Enums\ProjectFileStatus;
use App\Enums\ProjectKind;
use App\Enums\SourceAccess;
use App\Events\GenerationUpdated;
use App\Events\VersionUpdated;
use App\Exceptions\Evals\EvalProviderUnavailable;
use App\Exceptions\Evals\EvalRequiresSyncQueue;
use App\Exceptions\Evals\UnknownEvalDataset;
use App\Exceptions\Evals\UnknownEvalSkill;
use App\Models\AgentSkill;
use App\Models\Dataset;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Responses\Data\ToolCall;

usesTemporaryWorkspaces();
usesConfiguredAi();

beforeEach(function (): void {
    config()->set('services.builder.url', 'http://builder.test');
    Event::fake([GenerationUpdated::class, VersionUpdated::class]);
});

function evalCase(array $overrides = []): EvalCaseData
{
    return new EvalCaseData(...array_merge([
        'slug' => '01-produtos',
        'name' => 'Cadastro de produtos',
        'prompts' => ['Crie um cadastro de produtos'],
        'kind' => ProjectKind::App,
    ], $overrides));
}

function builderAnswers(array ...$results): void
{
    $sequence = Http::sequence();
    foreach ($results as $result) {
        $sequence->push($result);
    }
    Http::fake([
        'builder.test/build' => $sequence,
        'builder.test/check' => Http::response(['ok' => true, 'steps' => [['name' => 'tests', 'ok' => true, 'output' => '']]]),
    ]);
}

it('runs the prompts in a new project and passes when the build succeeds and expectations hold', function (): void {
    builderAnswers(['ok' => true, 'log' => ''], ['ok' => true, 'log' => '']);
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/pages/Produtos.tsx', 'content' => 'export default () => <h1 className="text-gray-700">Produtos</h1>;']),
        'Criei o cadastro.',
    ]);
    $user = User::factory()->create();

    $result = app(RunEvalCase::class)->handle(
        evalCase(['expectFiles' => ['src/pages/*.tsx'], 'expectContains' => ['Produtos']]),
        $user,
    );

    $project = Project::query()->sole();
    expect($result->passed())->toBeTrue()
        ->and($result->slug)->toBe('01-produtos')
        ->and($result->projectPublicId)->toBe($project->public_id)
        ->and($project->name)->toBe('Eval: Cadastro de produtos')
        ->and($project->owner_id)->toBe($user->id)
        ->and($result->chatVersions)->toBe(1)
        ->and($result->firstTryBuilds)->toBe(1)
        ->and($result->finalBuildOk)->toBeTrue()
        ->and($result->autofixAttempts)->toBe(0)
        ->and($result->typeErrorBuilds)->toBe(0)
        ->and($result->failedExpectations)->toBe([])
        ->and($result->styleViolations)->toBe(1)
        ->and($result->error)->toBeNull();
    CodeAgent::assertPrompted('Crie um cadastro de produtos');
});

it('counts the auto-fix attempts and type errors it took to get a working build', function (): void {
    builderAnswers(
        ['ok' => true, 'log' => ''],
        ['ok' => false, 'failure' => 'typecheck', 'log' => "Checks failed (typecheck, tests).\n\nType check failed (tsc):\nsrc/pages/Produtos.tsx(1,7): error TS2322"],
        ['ok' => true, 'log' => ''],
    );
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/pages/Produtos.tsx', 'content' => 'const n: number = "x";']),
        'Criei o cadastro.',
        new ToolCall('call_2', 'write_file', ['path' => 'src/pages/Produtos.tsx', 'content' => 'const n: number = 1;']),
        'Corrigi o tipo.',
    ]);

    $result = app(RunEvalCase::class)->handle(evalCase(), User::factory()->create());

    expect($result->chatVersions)->toBe(1)
        ->and($result->steps)->toBe(4)
        ->and($result->toolCalls)->toBe(2)
        ->and($result->firstTryBuilds)->toBe(0)
        ->and($result->autofixAttempts)->toBe(1)
        ->and($result->typeErrorBuilds)->toBe(1)
        ->and($result->finalBuildOk)->toBeTrue()
        ->and($result->passed())->toBeTrue();
});

it('reports the tests the auto-fix deleted to make the build pass', function (): void {
    builderAnswers(
        ['ok' => true, 'log' => ''],
        ['ok' => false, 'failure' => 'tests', 'log' => "Checks failed (tests).\n\nTests failed (vitest):\nFAIL src/lib/total.test.ts"],
        ['ok' => true, 'log' => ''],
    );
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/lib/total.test.ts', 'content' => 'test("soma", () => { expect(1).toBe(2); });']),
        'Criei o teste.',
        new ToolCall('call_2', 'delete_file', ['path' => 'src/lib/total.test.ts']),
        'Removi o teste.',
    ]);

    $result = app(RunEvalCase::class)->handle(evalCase(), User::factory()->create());

    expect($result->testTampering)->toBe(['v3 src/lib/total.test.ts: test file deleted']);
});

it('runs a planning case: answers each round with the recommended options and builds from the spec', function (): void {
    builderAnswers(['ok' => true, 'log' => ''], ['ok' => true, 'log' => ''], ['ok' => true, 'log' => '']);
    $round = fn (string $id, string $title): ToolCall => new ToolCall($id, 'ask_questions', ['questions' => [[
        'title' => $title,
        'type' => 'single',
        'options' => [
            ['label' => 'Recomendada', 'description' => 'a', 'recommended' => true],
            ['label' => 'Outra', 'description' => 'b', 'recommended' => false],
        ],
    ]]]);
    $spec = "# Trocas\n\n## Objetivo\nx\n\n## Quem usa e acesso\nx\n\n## Telas e fluxos\nx\n\n## Dados\nx\n\n## Regras de negócio\nx\n\n## Fora do escopo\nx\n\n## Decisões assumidas\nNenhuma.";
    CodeAgent::fake([
        $round('call_1', 'Quem usa?'),
        $round('call_2', 'Quais telas?'),
        new ToolCall('call_3', 'write_file', ['path' => 'SPEC.md', 'content' => $spec]),
        'Spec pronta.',
        new ToolCall('call_4', 'write_file', ['path' => 'src/pages/Produtos.tsx', 'content' => 'export default () => "Produtos";']),
        'App pronto.',
    ]);

    $result = app(RunEvalCase::class)->handle(evalCase(['plan' => true]), User::factory()->create());

    $project = Project::query()->sole();
    $requests = $project->messages()->where('role', 'user')->orderBy('id')->get();
    expect($requests->pluck('kind')->map->value->all())->toBe(['prompt', 'answers', 'answers', 'build_spec'])
        ->and($requests[0]->plan_mode)->toBeTrue()
        ->and($requests[1]->content)->toContain('Quem usa? → Recomendada')
        ->and($result->rounds)->toBe(2)
        ->and($result->questions)->toBe(2)
        ->and($result->specOk)->toBeTrue()
        ->and($result->passed())->toBeTrue();
});

it('runs a presentation case in a presentation, with its outline and its checks', function (): void {
    builderAnswers(['ok' => true, 'log' => ''], ['ok' => true, 'log' => ''], ['ok' => true, 'log' => '']);
    $outline = "# Resultado\n\n## Objetivo\nx\n\n## Público e reunião\nx\n\n## Roteiro\n1. Capa\n\n## Dados\nx\n\n## Fora do escopo\nx\n\n## Decisões assumidas\nNenhuma.";
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'SPEC.md', 'content' => $outline]),
        'Roteiro pronto.',
        new ToolCall('call_2', 'write_file', ['path' => 'src/deck.ts', 'content' => 'export default {}']),
        'Apresentação pronta.',
    ]);

    $result = app(RunEvalCase::class)->handle(evalCase(['plan' => true, 'kind' => ProjectKind::Deck]), User::factory()->create());

    expect(Project::query()->sole()->kind)->toBe(ProjectKind::Deck)
        ->and($result->specOk)->toBeTrue()
        ->and($result->passed())->toBeTrue();
    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/check') && $request['kind'] === 'deck');
});

it('answers a round the agent asks outside the planning mode too', function (): void {
    builderAnswers(['ok' => true, 'log' => ''], ['ok' => true, 'log' => '']);
    CodeAgent::fake([
        new ToolCall('call_1', 'ask_questions', ['questions' => [[
            'title' => 'Quem usa?', 'type' => 'single',
            'options' => [['label' => 'Loja', 'description' => 'a', 'recommended' => true], ['label' => 'Todos', 'description' => 'b', 'recommended' => false]],
        ]]]),
        new ToolCall('call_2', 'write_file', ['path' => 'src/pages/Produtos.tsx', 'content' => 'export default () => "Produtos";']),
        'Pronto.',
    ]);

    $result = app(RunEvalCase::class)->handle(evalCase(), User::factory()->create());

    expect($result->rounds)->toBe(1)
        ->and($result->specOk)->toBeNull()
        ->and($result->chatVersions)->toBe(1);
});

it('fails when the final build is still broken', function (): void {
    builderAnswers(['ok' => true, 'log' => ''], ['ok' => false, 'failure' => 'code', 'log' => 'boom'], ['ok' => false, 'failure' => 'code', 'log' => 'boom'], ['ok' => false, 'failure' => 'code', 'log' => 'boom']);
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/a.ts', 'content' => '1']), 'a',
        new ToolCall('call_2', 'write_file', ['path' => 'src/a.ts', 'content' => '2']), 'b',
        new ToolCall('call_3', 'write_file', ['path' => 'src/a.ts', 'content' => '3']), 'c',
    ]);

    $result = app(RunEvalCase::class)->handle(evalCase(), User::factory()->create());

    expect($result->autofixAttempts)->toBe(2)
        ->and($result->finalBuildOk)->toBeFalse()
        ->and($result->passed())->toBeFalse();
});

it('lists the expectations the generated code does not meet', function (): void {
    builderAnswers(['ok' => true, 'log' => ''], ['ok' => true, 'log' => '']);
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/lib/util.ts', 'content' => 'export const x = 1;']),
        'Pronto.',
    ]);

    $result = app(RunEvalCase::class)->handle(
        evalCase(['expectFiles' => ['src/pages/Estoque*.tsx'], 'expectContains' => ['Estoque']]),
        User::factory()->create(),
    );

    expect($result->failedExpectations)->toBe(['file src/pages/Estoque*.tsx', 'text "Estoque"'])
        ->and($result->passed())->toBeFalse();
});

it('checks app.config.json and code that must not be there', function (): void {
    builderAnswers(['ok' => true, 'log' => ''], ['ok' => true, 'log' => '']);
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'app.config.json', 'content' => '{"roles": {"aprovador": "TI"}}']),
        new ToolCall('call_2', 'write_file', ['path' => 'src/lib/acesso.ts', 'content' => 'export const ti = (email: string) => email === "ti@promofarma.com.br";']),
        'Pronto.',
    ]);

    $result = app(RunEvalCase::class)->handle(
        evalCase(['expectConfig' => ['roles', 'managedBy'], 'expectAbsent' => ['/===\\s*["\'][^"\'\\s]+@/']]),
        User::factory()->create(),
    );

    expect($result->failedExpectations)->toBe(['config "managedBy"', 'absent /===\\s*["\'][^"\'\\s]+@/']);
});

it('fails a case where the agent changes nothing', function (): void {
    builderAnswers(['ok' => true, 'log' => '']);
    CodeAgent::fake(['Não entendi o pedido.']);

    $result = app(RunEvalCase::class)->handle(evalCase(), User::factory()->create());

    expect($result->chatVersions)->toBe(0)
        ->and($result->passed())->toBeFalse();
});

it('records an agent failure as the error of the case', function (): void {
    builderAnswers(['ok' => true, 'log' => '']);
    CodeAgent::fake(fn () => throw new RuntimeException('provider down'));

    $result = app(RunEvalCase::class)->handle(evalCase(), User::factory()->create());

    expect($result->error)->toContain('provider down')
        ->and($result->failedAnswers)->toBe(1)
        ->and($result->passed())->toBeFalse();
});

it('gives the eval account approved access to the datasets of the case', function (): void {
    builderAnswers(['ok' => true, 'log' => ''], ['ok' => true, 'log' => '']);
    CodeAgent::fake([new ToolCall('call_1', 'write_file', ['path' => 'src/a.ts', 'content' => '1']), 'ok']);
    $dataset = Dataset::factory()->create(['name' => 'produtos_ativos']);

    app(RunEvalCase::class)->handle(evalCase(['datasets' => ['produtos_ativos']]), User::factory()->create());

    expect(Dataset::query()->usableBy(Project::query()->sole())->pluck('id')->all())->toBe([$dataset->id]);
});

it('adds a free dataset of the case to the eval project', function (): void {
    builderAnswers(['ok' => true, 'log' => ''], ['ok' => true, 'log' => '']);
    CodeAgent::fake([new ToolCall('call_1', 'write_file', ['path' => 'src/a.ts', 'content' => '1']), 'ok']);
    $dataset = Dataset::factory()->access(SourceAccess::Free)->create(['name' => 'feriados']);

    app(RunEvalCase::class)->handle(evalCase(['datasets' => ['feriados']]), User::factory()->create());

    expect(Dataset::query()->usableBy(Project::query()->sole())->pluck('id')->all())->toBe([$dataset->id]);
});

it('refuses a case that names an unknown dataset before creating anything', function (): void {
    Http::fake();

    expect(fn () => app(RunEvalCase::class)->handle(evalCase(['datasets' => ['nao_existe']]), User::factory()->create()))
        ->toThrow(UnknownEvalDataset::class, 'nao_existe');
    expect(Project::query()->count())->toBe(0);
});

it('turns on the catalog skills of the case in the project', function (): void {
    builderAnswers(['ok' => true, 'log' => ''], ['ok' => true, 'log' => '']);
    CodeAgent::fake([new ToolCall('call_1', 'write_file', ['path' => 'src/a.ts', 'content' => '1']), 'ok']);
    $skill = AgentSkill::factory()->create(['name' => 'laws-of-ux']);

    app(RunEvalCase::class)->handle(evalCase(['skills' => ['laws-of-ux']]), User::factory()->create());

    expect(Project::query()->sole()->agentSkills()->pluck('agent_skills.id')->all())->toBe([$skill->id]);
});

it('turns the project emails on when the case asks for them', function (): void {
    builderAnswers(['ok' => true, 'log' => ''], ['ok' => true, 'log' => '']);
    CodeAgent::fake([new ToolCall('call_1', 'write_file', ['path' => 'src/a.ts', 'content' => '1']), 'ok']);

    app(RunEvalCase::class)->handle(evalCase(['emails' => true]), User::factory()->create());

    expect(Project::query()->sole()->emailsEnabled())->toBeTrue();
});

it('refuses a case that names an unknown or turned off catalog skill before creating anything', function (): void {
    Http::fake();

    AgentSkill::factory()->inactive()->create(['name' => 'desligada']);

    expect(fn () => app(RunEvalCase::class)->handle(evalCase(['skills' => ['nao-existe']]), User::factory()->create()))
        ->toThrow(UnknownEvalSkill::class, 'nao-existe');
    expect(fn () => app(RunEvalCase::class)->handle(evalCase(['skills' => ['desligada']]), User::factory()->create()))
        ->toThrow(UnknownEvalSkill::class, 'desligada');
    expect(Project::query()->count())->toBe(0);
});

it('refuses to run when queued work would not finish before the result is read', function (): void {
    config()->set('queue.default', 'redis');
    Http::fake();

    expect(fn () => app(RunEvalCase::class)->handle(evalCase(), User::factory()->create()))
        ->toThrow(EvalRequiresSyncQueue::class);
    expect(Project::query()->count())->toBe(0);
});

it('stops instead of measuring when the provider refuses to answer', function (): void {
    builderAnswers(['ok' => true, 'log' => '']);
    CodeAgent::fake(fn () => throw new InsufficientCreditsException('You have no credits remaining.'));

    expect(fn () => app(RunEvalCase::class)->handle(evalCase(), User::factory()->create()))
        ->toThrow(EvalProviderUnavailable::class, 'no credits');
});

it('counts the test files the agent wrote and runs the checks on the final code', function (): void {
    builderAnswers(['ok' => true, 'log' => ''], ['ok' => true, 'log' => '']);
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/lib/total.ts', 'content' => 'export const total = 1;']),
        new ToolCall('call_2', 'write_file', ['path' => 'src/lib/total.test.ts', 'content' => 'test']),
        new ToolCall('call_3', 'write_file', ['path' => 'src/components/Total.test.tsx', 'content' => 'test']),
        'Pronto.',
    ]);

    $result = app(RunEvalCase::class)->handle(evalCase(), User::factory()->create());

    expect($result->testFiles)->toBe(2)
        ->and($result->finalChecksOk)->toBeTrue();
    Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/check'));
});

it('also stops when a streamed response only says the credits are over', function (string $message): void {
    builderAnswers(['ok' => true, 'log' => '']);
    CodeAgent::fake(fn () => throw new RuntimeException($message));

    expect(fn () => app(RunEvalCase::class)->handle(evalCase(), User::factory()->create()))
        ->toThrow(EvalProviderUnavailable::class);
})->with([
    'You have no credits remaining. Add credits to continue using the API.',
    'insufficient_quota: You exceeded your current quota, please check your plan and billing details.',
]);

it('uploads the case files to the project and attaches them to the first prompt', function (): void {
    Storage::fake('local');
    config()->set('promobuilder.evals.cases_path', $cases = temporaryDirectory('eval-cases-'));
    File::ensureDirectoryExists("{$cases}/fixtures");
    file_put_contents("{$cases}/fixtures/lojas.csv", "loja,meta\nCentro,1000\n");
    builderAnswers(['ok' => true, 'log' => '']);
    CodeAgent::fake(['Li a planilha.']);

    app(RunEvalCase::class)->handle(evalCase(['files' => ['fixtures/lojas.csv']]), User::factory()->create());

    $file = Project::query()->sole()->files()->sole();
    expect($file->name)->toBe('lojas.csv')
        ->and($file->status)->toBe(ProjectFileStatus::Ready)
        ->and(Message::query()->where('role', MessageRole::User->value)->oldest('id')->first()->attachments)->toBe([$file->id]);
    CodeAgent::assertPrompted(fn ($agentPrompt): bool => str_contains($agentPrompt->prompt, 'lojas.csv'));
});

it('counts and checks only the code the agent wrote in a presentation, not the platform files it ships with', function (): void {
    builderAnswers(['ok' => true, 'log' => ''], ['ok' => true, 'log' => '']);
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/data/vendas.ts', 'content' => 'export const vendas = 1;']),
        new ToolCall('call_2', 'write_file', ['path' => 'src/data/vendas.test.ts', 'content' => 'test']),
        'Pronto.',
    ]);

    $result = app(RunEvalCase::class)->handle(evalCase(['kind' => ProjectKind::Deck, 'expectAbsent' => ['/pb\.db\./']]), User::factory()->create());

    expect($result->testFiles)->toBe(1)
        ->and($result->failedExpectations)->toBe([]);
});
