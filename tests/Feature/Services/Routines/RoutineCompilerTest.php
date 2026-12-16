<?php

declare(strict_types=1);

use App\Data\Emails\EmailTemplateData;
use App\Data\Routines\RoutineData;
use App\Enums\EmailVariableType;
use App\Enums\Frequency;
use App\Exceptions\Routines\InvalidRoutine;
use App\Services\Routines\RoutineCompiler;

function compileRoutine(array $routine, string $name = 'estoque-baixo'): array
{
    $templates = ['estoque-baixo' => new EmailTemplateData('estoque-baixo', 'Estoque baixo', ['total' => EmailVariableType::Number, 'dia' => EmailVariableType::String, 'link' => EmailVariableType::Url], '<p>{{total}}</p>')];

    return app(RoutineCompiler::class)->compile(["{$name}.json" => json_encode($routine)], $templates, ['produtos', 'alertas'], ['vendas_do_dia']);
}

function validRoutine(array $overrides = []): array
{
    return [
        'description' => 'Avisa compras do estoque baixo',
        'schedule' => ['frequency' => 'weekly', 'weekday' => 1, 'time' => '08:00'],
        'read' => ['table' => 'produtos', 'where' => ['estoque' => ['lt' => 10]]],
        'actions' => [
            ['email' => ['template' => 'estoque-baixo', 'to' => ['compras@promofarma.com.br'], 'vars' => ['total' => '{{count}}', 'dia' => 'Hoje é {{today}}', 'link' => 'https://x.promofarma.com.br'], 'attachRows' => 'produtos.csv']],
            ['insert' => ['table' => 'alertas', 'values' => ['produto' => '{{row.nome}}', 'dia' => '{{today}}']]],
            ['update' => ['table' => 'produtos', 'values' => ['alertado' => true]]],
        ],
        ...$overrides,
    ];
}

it('compiles a routine with its schedule, source and actions', function (): void {
    $routine = compileRoutine(validRoutine())['estoque-baixo'];

    expect($routine->description)->toBe('Avisa compras do estoque baixo')
        ->and($routine->schedule->frequency)->toBe(Frequency::Weekly)
        ->and($routine->schedule->weekday)->toBe(1)
        ->and($routine->schedule->summary())->toBe('Toda segunda-feira às 08:00')
        ->and($routine->onlyWithRows)->toBeTrue()
        ->and($routine->read)->toBe(['table' => 'produtos', 'where' => ['estoque' => ['lt' => 10]]])
        ->and($routine->actions)->toHaveCount(3)
        ->and($routine->companySources())->toBe(['queries' => [], 'datasets' => []]);
});

it('keeps the routine the same through the version it is frozen in', function (): void {
    $routine = compileRoutine(validRoutine(['runWhen' => 'always']))['estoque-baixo'];

    expect(RoutineData::fromStored('estoque-baixo', $routine->toStored()))->toEqual($routine);
});

it('names the company data a routine reads, for the approval check', function (): void {
    $dataset = compileRoutine(validRoutine(['read' => ['dataset' => 'produtos_loja'], 'actions' => [validRoutine()['actions'][0]]]))['estoque-baixo'];
    $query = compileRoutine(validRoutine(['read' => ['companyQuery' => 'estoque_por_loja', 'params' => ['loja' => 12]], 'actions' => [validRoutine()['actions'][0]]]))['estoque-baixo'];

    expect($dataset->companySources())->toBe(['queries' => [], 'datasets' => ['produtos_loja']])
        ->and($query->companySources())->toBe(['queries' => ['estoque_por_loja'], 'datasets' => []]);
});

it('compiles a project without routines to none', function (): void {
    expect(app(RoutineCompiler::class)->compile([], [], [], []))->toBe([]);
});

it('refuses a routine the platform could not run', function (array $routine, string $message): void {
    expect(fn () => compileRoutine($routine))->toThrow(InvalidRoutine::class, $message);
})->with([
    'unknown key' => [validRoutine(['when' => 'rows']), 'unknown key "when"'],
    'no schedule' => [validRoutine(['schedule' => null]), 'schedule'],
    'weekly without a weekday' => [validRoutine(['schedule' => ['frequency' => 'weekly', 'time' => '08:00']]), 'weekday'],
    'monthly after the 28th' => [validRoutine(['schedule' => ['frequency' => 'monthly', 'monthDay' => 31, 'time' => '08:00']]), 'monthDay'],
    'hourly' => [validRoutine(['schedule' => ['frequency' => 'hourly', 'time' => '08:00']]), 'frequency'],
    'bad time' => [validRoutine(['schedule' => ['frequency' => 'daily', 'time' => '8h']]), 'time'],
    'two sources' => [validRoutine(['read' => ['table' => 'produtos', 'dataset' => 'x']]), 'exactly one'],
    'unknown table' => [validRoutine(['read' => ['table' => 'clientes']]), 'table "clientes"'],
    'unknown app query' => [validRoutine(['read' => ['query' => 'nada']]), 'query "nada"'],
    'params on a table' => [validRoutine(['read' => ['table' => 'produtos', 'params' => ['a' => 1]]]), 'takes where, not "params"'],
    'extra key on an action' => [validRoutine(['actions' => [['insert' => ['table' => 'alertas', 'values' => ['x' => 1]], 'where' => []]]]), 'exactly one'],
    'placeholder in where' => [validRoutine(['read' => ['table' => 'produtos', 'where' => ['dia' => ['gte' => '{{today}}']]]]), 'no placeholders'],
    'placeholder in params' => [validRoutine(['read' => ['companyQuery' => 'x', 'params' => ['dia' => '{{today}}']]]), 'no placeholders'],
    'param not a value' => [validRoutine(['read' => ['companyQuery' => 'x', 'params' => ['lojas' => [1, 2]]]]), 'read.params.lojas'],
    'number variable given text' => [validRoutine(['actions' => [['email' => ['template' => 'estoque-baixo', 'to' => ['a@promofarma.com.br'], 'vars' => ['total' => '5', 'dia' => 'x']]]]]), '"total" takes a number'],
    'count in a url variable' => [validRoutine(['actions' => [['email' => ['template' => 'estoque-baixo', 'to' => ['a@promofarma.com.br'], 'vars' => ['total' => 1, 'dia' => 'x', 'link' => '{{count}}']]]]]), '"link" takes an http or https address'],
    'where not an object' => [validRoutine(['read' => ['table' => 'produtos', 'where' => ['a']]]), 'where'],
    'no actions' => [validRoutine(['actions' => []]), 'actions'],
    'two kinds in one action' => [validRoutine(['actions' => [['email' => [], 'insert' => []]]]), 'exactly one'],
    'unknown template' => [validRoutine(['actions' => [['email' => ['template' => 'nada', 'to' => ['a@promofarma.com.br']]]]]), 'template "nada"'],
    'missing variable' => [validRoutine(['actions' => [['email' => ['template' => 'estoque-baixo', 'to' => ['a@promofarma.com.br'], 'vars' => ['total' => 1]]]]]), 'needs the variables: dia, link'],
    'undeclared variable' => [validRoutine(['actions' => [['email' => ['template' => 'estoque-baixo', 'to' => ['a@promofarma.com.br'], 'vars' => ['x' => 1, 'total' => 1, 'dia' => 'x', 'link' => 'https://x.br']]]]]), 'variable "x"'],
    'row in an email' => [validRoutine(['actions' => [['email' => ['template' => 'estoque-baixo', 'to' => ['a@promofarma.com.br'], 'vars' => ['total' => 1, 'dia' => '{{row.nome}}', 'link' => 'https://x.br']]]]]), '{{row.nome}}'],
    'bad recipient' => [validRoutine(['actions' => [['email' => ['template' => 'estoque-baixo', 'to' => ['ninguem'], 'vars' => ['total' => 1, 'dia' => 'x', 'link' => 'https://x.br']]]]]), 'ninguem'],
    'csv name' => [validRoutine(['actions' => [['email' => ['template' => 'estoque-baixo', 'to' => ['a@promofarma.com.br'], 'vars' => ['total' => 1, 'dia' => 'x', 'link' => 'https://x.br'], 'attachRows' => 'x.exe']]]]), 'attachRows'],
    'unknown placeholder' => [validRoutine(['actions' => [['insert' => ['table' => 'alertas', 'values' => ['dia' => '{{ontem}}']]]]]), '{{ontem}}'],
    'insert without values' => [validRoutine(['actions' => [['insert' => ['table' => 'alertas', 'values' => []]]]]), 'values'],
    'update of another table' => [validRoutine(['actions' => [['update' => ['table' => 'alertas', 'values' => ['x' => 1]]]]]), 'only the table the routine reads'],
]);

it('refuses a file name that is not kebab-case and a file that is not JSON', function (): void {
    expect(fn () => compileRoutine(validRoutine(), 'Estoque_Baixo'))->toThrow(InvalidRoutine::class, 'kebab-case')
        ->and(fn () => app(RoutineCompiler::class)->compile(['x.json' => '{'], [], [], []))->toThrow(InvalidRoutine::class, 'invalid JSON');
});
