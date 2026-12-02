<?php

declare(strict_types=1);

use App\Ai\ActivityLog;

it('keeps what the agent did in order, merging text and thoughts between tool calls', function (): void {
    $log = new ActivityLog;
    $log->thought('Preciso ver ');
    $log->thought('o formulário.');
    $log->text('Vou examinar ');
    $log->text('o formulário.');
    $log->toolCall('call_1', 'read_file', 'Lendo src/App.tsx');
    $log->toolResult('call_1', successful: true);
    $log->toolCall('call_2', 'write_file', 'Editando src/App.tsx');
    $log->toolResult('call_2', successful: false);
    $log->text('Pronto.');

    expect($log->entries())->toBe([
        ['type' => 'thought', 'text' => 'Preciso ver o formulário.'],
        ['type' => 'text', 'text' => 'Vou examinar o formulário.'],
        ['type' => 'tool', 'name' => 'read_file', 'label' => 'Lendo src/App.tsx', 'ok' => true],
        ['type' => 'tool', 'name' => 'write_file', 'label' => 'Editando src/App.tsx', 'ok' => false],
        ['type' => 'text', 'text' => 'Pronto.'],
    ])->and($log->toolCount())->toBe(2);
});

it('drops blank text and keeps a tool without a result as unknown', function (): void {
    $log = new ActivityLog;
    $log->text("  \n");
    $log->toolCall('call_1', 'list_files', 'Analisando os arquivos');

    expect($log->entries())->toBe([
        ['type' => 'tool', 'name' => 'list_files', 'label' => 'Analisando os arquivos', 'ok' => null],
    ]);
});
