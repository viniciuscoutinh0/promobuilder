<?php

declare(strict_types=1);

use App\Support\ProjectName;

it('names a project after what the request asks for', function (string $prompt, string $name): void {
    expect(ProjectName::fromPrompt($prompt))->toBe($name);
})->with([
    ['Quero um app de controle de trocas de produtos nas lojas.', 'Controle de trocas de produtos'],
    ['Crie uma tela de cadastro de fornecedores', 'Cadastro de fornecedores'],
    ['Preciso de um painel de vendas por loja e por semana com metas', 'Painel de vendas por loja'],
    ['mural de fotos da confraternização', 'Mural de fotos da confraternização'],
    ['   ', 'Novo projeto'],
]);
