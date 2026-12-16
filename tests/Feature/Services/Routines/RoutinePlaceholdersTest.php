<?php

declare(strict_types=1);

use App\Exceptions\Routines\RoutineFailed;
use App\Services\Routines\RoutinePlaceholders;

it('keeps the type of a placeholder alone and writes it as text inside a text', function (): void {
    $this->travelTo('2026-12-16 01:30:00'); // still the 15th in Brasília
    $rows = [['nome' => 'Dipirona', 'estoque' => 3, 'tags' => ['a']]];
    $fill = fn (mixed $value) => app(RoutinePlaceholders::class)->fill($value, $rows, $rows[0]);

    expect($fill('{{count}}'))->toBe(1)
        ->and($fill('{{ row.estoque }}'))->toBe(3)
        ->and($fill('{{today}}'))->toBe('2026-12-15')
        ->and($fill('{{row.nome}} tem {{row.estoque}} ({{row.tags}})'))->toBe('Dipirona tem 3 (["a"])')
        ->and($fill(true))->toBeTrue()
        ->and(fn () => $fill('{{row.marca}}'))->toThrow(RoutineFailed::class, 'marca');
});
