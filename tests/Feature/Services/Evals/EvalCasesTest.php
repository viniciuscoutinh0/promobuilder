<?php

declare(strict_types=1);

use App\Enums\ProjectKind;
use App\Exceptions\Evals\InvalidEvalCase;
use App\Services\Evals\EvalCases;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->casesPath = temporaryDirectory('promobuilder-evals-');
});

it('reads every case of the directory in file name order', function (): void {
    File::put($this->casesPath.'/02-estoque.yaml', "name: Estoque\nprompts:\n  - Crie um controle de estoque\n");
    File::put($this->casesPath.'/01-vendas.yaml', <<<'YAML'
        name: Dashboard de vendas
        prompts:
          - Crie um dashboard de vendas
          - Adicione um filtro por loja
        datasets: [vendas_por_loja]
        expect:
          files: ['src/pages/*.tsx']
          contains: [Vendas, Loja]
        YAML);

    $cases = app(EvalCases::class)->load($this->casesPath);

    expect($cases)->toHaveCount(2)
        ->and($cases[0]->slug)->toBe('01-vendas')
        ->and($cases[0]->name)->toBe('Dashboard de vendas')
        ->and($cases[0]->prompts)->toBe(['Crie um dashboard de vendas', 'Adicione um filtro por loja'])
        ->and($cases[0]->datasets)->toBe(['vendas_por_loja'])
        ->and($cases[0]->expectFiles)->toBe(['src/pages/*.tsx'])
        ->and($cases[0]->expectContains)->toBe(['Vendas', 'Loja'])
        ->and($cases[1]->slug)->toBe('02-estoque')
        ->and($cases[1]->datasets)->toBe([])
        ->and($cases[1]->expectContains)->toBe([]);
});

it('keeps only the requested cases', function (): void {
    File::put($this->casesPath.'/01-vendas.yaml', "name: Vendas\nprompts: [Crie vendas]\n");
    File::put($this->casesPath.'/02-estoque.yaml', "name: Estoque\nprompts: [Crie estoque]\n");

    $cases = app(EvalCases::class)->load($this->casesPath, ['02-estoque']);

    expect($cases)->toHaveCount(1)
        ->and($cases[0]->slug)->toBe('02-estoque');
});

it('rejects a requested case that does not exist', function (): void {
    File::put($this->casesPath.'/01-vendas.yaml', "name: Vendas\nprompts: [Crie vendas]\n");

    expect(fn () => app(EvalCases::class)->load($this->casesPath, ['99-nada']))
        ->toThrow(InvalidEvalCase::class, '99-nada');
});

it('rejects a case file that is not a valid case', function (string $contents): void {
    File::put($this->casesPath.'/01-quebrado.yaml', $contents);

    expect(fn () => app(EvalCases::class)->load($this->casesPath))
        ->toThrow(InvalidEvalCase::class, '01-quebrado');
})->with([
    'invalid yaml' => ["name: [unclosed\n"],
    'no name' => ["prompts: [Crie vendas]\n"],
    'no prompts' => ["name: Vendas\nprompts: []\n"],
    'prompt not text' => ["name: Vendas\nprompts: [{a: b}]\n"],
    'expectation not a list' => ["name: Vendas\nprompts: [Crie]\nexpect:\n  contains: Vendas\n"],
    'absent not a regex' => ["name: Vendas\nprompts: [Crie]\nexpect:\n  absent: ['/[unclosed/']\n"],
    'unknown kind' => ["name: Vendas\nkind: planilha\nprompts: [Crie]\n"],
]);

it('reads the kind of project a case creates, an app unless it says otherwise', function (): void {
    File::put($this->casesPath.'/01-vendas.yaml', "name: Vendas\nprompts: [Crie vendas]\n");
    File::put($this->casesPath.'/02-resultado.yaml', "name: Resultado\nkind: deck\nprompts: [Monte o resultado]\n");

    $cases = app(EvalCases::class)->load($this->casesPath);

    expect($cases[0]->kind)->toBe(ProjectKind::App)
        ->and($cases[1]->kind)->toBe(ProjectKind::Deck);
});

it('ships only valid cases', function (): void {
    $cases = app(EvalCases::class)->load(base_path('tests/evals'));

    expect($cases)->not->toBeEmpty();
});
