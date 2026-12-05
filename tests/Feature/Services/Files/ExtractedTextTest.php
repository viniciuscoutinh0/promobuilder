<?php

declare(strict_types=1);

use App\Services\Files\ExtractedText;

it('finds a section it wrote by the start of its name, ignoring case', function (): void {
    $text = implode("\n\n", [
        ExtractedText::section(ExtractedText::sheet('Lojas').' (2 linhas de dados)', '| loja |'),
        ExtractedText::section(ExtractedText::page(2), 'Prazo de troca: 7 dias.'),
    ]);

    expect(ExtractedText::find($text, 'aba: lojas'))->toStartWith('## Aba: Lojas (2 linhas de dados)')->toContain('| loja |')
        ->and(ExtractedText::find($text, 'Página 2'))->toContain('Prazo de troca')->not->toContain('loja')
        ->and(ExtractedText::find($text, 'Slide 1'))->toBeNull();
});

it('tells each line the section it sits in', function (): void {
    $text = "Capa\n\n".ExtractedText::section(ExtractedText::slide(2), 'Metas');

    expect(collect(ExtractedText::lines($text))->firstWhere('line', 'Metas')['section'])->toBe('Slide 2')
        ->and(collect(ExtractedText::lines($text))->firstWhere('line', 'Capa')['section'])->toBe('');
});
