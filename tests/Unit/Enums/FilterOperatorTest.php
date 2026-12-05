<?php

declare(strict_types=1);

use App\Enums\FilterOperator;
use Illuminate\Database\SQLiteConnection;

/**
 * @return list<string> The string literals of `export type {$name} = "a" | "b";` in the template SDK.
 */
function sdkUnion(string $name): array
{
    $source = (string) file_get_contents(dirname(__DIR__, 3).'/resources/project-template/src/lib/promobuilder.ts');
    preg_match('/^export type '.$name.' = ([^;]+);/m', $source, $match);
    preg_match_all('/"([^"]+)"/', $match[1] ?? '', $literals);

    return $literals[1];
}

/**
 * @param  list<FilterOperator>  $operators
 * @return list<string>
 */
function operatorValues(array $operators): array
{
    $values = array_map(fn (FilterOperator $operator): string => $operator->value, $operators);
    sort($values);

    return $values;
}

it('offers the SDK exactly the operators the gateway accepts on app tables and datasets', function (): void {
    $tables = sdkUnion('Operator');
    $datasets = sdkUnion('DatasetOperator');
    sort($tables);
    sort($datasets);

    expect($tables)->toBe(operatorValues(FilterOperator::forAppTables()))
        ->and($datasets)->toBe(operatorValues(FilterOperator::forDatasets()));
});

it('documents exactly the operators of each path in the agent skills', function (string $skill, array $operators): void {
    $text = (string) file_get_contents(dirname(__DIR__, 3)."/resources/agent-skills/{$skill}/SKILL.md");

    // The `where` syntax: `column: { eq | ne | …: value }`, `column: { in: [values] }`.
    preg_match_all('/column: \{ ([^}]+) \}/', $text, $blocks);
    $documented = [];
    foreach ($blocks[1] as $block) {
        foreach (explode('|', (string) preg_replace('/:.*$/', '', $block)) as $name) {
            $documented[] = trim($name);
        }
    }
    $documented = array_values(array_unique($documented));
    sort($documented);

    expect($documented)->toBe(operatorValues($operators));
})->with([
    'app tables' => ['sqlite-data', FilterOperator::forAppTables()],
    'datasets' => ['company-datasets', FilterOperator::forDatasets()],
]);

it('keeps NULL rows on app tables for ne but not on datasets', function (): void {
    $pdo = new PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE t (x INTEGER); INSERT INTO t VALUES (1), (2), (NULL)');

    [$condition, $bindings] = FilterOperator::Ne->appTableSql('"x"', 1);
    $appTable = $pdo->prepare("SELECT count(*) FROM t WHERE {$condition}");
    $appTable->execute($bindings);

    $dataset = (new SQLiteConnection($pdo))->query()->from('t');
    FilterOperator::Ne->applyToDataset($dataset, 'x', 1);

    expect($appTable->fetchColumn())->toBe(2)
        ->and($dataset->count())->toBe(1);
});
