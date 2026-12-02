<?php

declare(strict_types=1);

use App\Actions\Projects\NameProjectFromPrompt;

it('names a project after what the request asks for', function (string $prompt, string $name): void {
    expect(app(NameProjectFromPrompt::class)->handle($prompt))->toBe($name);
})->with([
    ['Quero um app de controle de trocas de produtos nas lojas.', 'Controle de trocas de produtos'],
    ['Crie uma tela de cadastro de fornecedores', 'Cadastro de fornecedores'],
    ['Preciso de um painel de vendas por loja e por semana com metas', 'Painel de vendas por loja'],
    ['mural de fotos da confraternização', 'Mural de fotos da confraternização'],
    ['   ', 'Novo projeto'],
    ["Um painel de metas\ncom gráfico por loja", 'Painel de metas'],
]);
