<?php

declare(strict_types=1);

use App\Ai\ActivityLog;
use Laravel\Ai\Responses\Data\TextUsage;

it('keeps what the agent did in order, merging text and thoughts between tool calls', function (): void {
    $log = new ActivityLog;
    $log->thought('Preciso ver ');
    $log->thought('o formulário.');
    $log->text('Vou examinar ');
    $log->text('o formulário.');
    $log->toolCall('call_1', 'read_file', 'Lendo src/App.tsx', ['path' => 'src/App.tsx']);
    $log->step(new TextUsage(1200, 80, cacheReadInputTokens: 900, reasoningTokens: 30));
    $log->toolResult('call_1', successful: true);
    $log->toolCall('call_2', 'write_file', 'Editando src/App.tsx');
    $log->toolResult('call_2', successful: false);
    $log->text('Pronto.');

    expect($log->entries())->toBe([
        ['type' => 'thought', 'text' => 'Preciso ver o formulário.'],
        ['type' => 'text', 'text' => 'Vou examinar o formulário.'],
        ['type' => 'tool', 'name' => 'read_file', 'label' => 'Lendo src/App.tsx', 'ok' => true, 'arguments' => '{"path":"src/App.tsx"}'],
        ['type' => 'step', 'input' => 1200, 'output' => 80, 'cache_read' => 900, 'cache_write' => null, 'reasoning' => 30],
        ['type' => 'tool', 'name' => 'write_file', 'label' => 'Editando src/App.tsx', 'ok' => false, 'arguments' => '{}'],
        ['type' => 'text', 'text' => 'Pronto.'],
    ])->and($log->toolCount())->toBe(2);
});

it('drops blank text and keeps a tool without a result as unknown', function (): void {
    $log = new ActivityLog;
    $log->text("  \n");
    $log->toolCall('call_1', 'list_files', 'Analisando os arquivos');

    expect($log->entries())->toBe([
        ['type' => 'tool', 'name' => 'list_files', 'label' => 'Analisando os arquivos', 'ok' => null, 'arguments' => '{}'],
    ]);
});

it('clips long tool arguments', function (): void {
    $log = new ActivityLog;
    $log->toolCall('call_1', 'write_file', 'Editando src/App.tsx', ['path' => 'src/App.tsx', 'content' => str_repeat('á', 5000)]);

    $arguments = $log->entries()[0]['arguments'];
    expect(mb_strlen($arguments))->toBe(ActivityLog::ARGUMENTS_LIMIT + 1)
        ->and($arguments)->toStartWith('{"path":"src/App.tsx","content":"áá')->toEndWith('…');
});
