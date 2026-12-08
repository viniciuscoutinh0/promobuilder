<?php

declare(strict_types=1);

use App\Data\Emails\EmailTemplateData;
use App\Enums\EmailVariableType;
use App\Exceptions\Emails\InvalidEmailVariables;
use App\Services\Emails\EmailTemplateRenderer;

function orderTemplate(): EmailTemplateData
{
    return new EmailTemplateData(
        name: 'pedido-confirmado',
        subject: 'Pedido {{numero}} confirmado',
        variables: ['numero' => EmailVariableType::Number, 'cliente' => EmailVariableType::String, 'link' => EmailVariableType::Url],
        html: '<p>Olá, {{cliente}}.</p><p><a href="{{link}}">Ver pedido {{numero}}</a></p>',
    );
}

it('fills the template inside the platform layout, with every value escaped', function (): void {
    $email = app(EmailTemplateRenderer::class)->render(orderTemplate(), [
        'numero' => 1234, 'cliente' => '<b>Ana</b> & "Cia"', 'link' => 'https://pedidos.apps.promofarma.int/p/1234',
    ], 'Pedidos & Trocas');

    expect($email->subject)->toBe('Pedido 1.234 confirmado')
        ->and($email->html)
        ->toContain('Olá, &lt;b&gt;Ana&lt;/b&gt; &amp; &quot;Cia&quot;.')
        ->toContain('href="https://pedidos.apps.promofarma.int/p/1234"')
        ->toContain('Pedidos &amp; Trocas')
        ->toContain('Enviado pelo app Pedidos &amp; Trocas via PromoBuilder')
        ->not->toContain('<b>Ana</b>')
        ->and($email->text)
        ->toContain('Olá, <b>Ana</b> & "Cia".')
        ->toContain('Ver pedido 1.234 (https://pedidos.apps.promofarma.int/p/1234)');
});

it('keeps a subject on one line', function (): void {
    $email = app(EmailTemplateRenderer::class)->render(orderTemplate(), ['numero' => 1, 'cliente' => 'Ana', 'link' => 'https://x.int'], 'App');
    $template = new EmailTemplateData('aviso', 'Oi {{nome}}', ['nome' => EmailVariableType::String], '<p>Oi</p>');

    expect(app(EmailTemplateRenderer::class)->render($template, ['nome' => "Ana\r\nBcc: x@y.com"], 'App')->subject)->toBe('Oi Ana Bcc: x@y.com')
        ->and($email->subject)->toBe('Pedido 1 confirmado');
});

it('refuses variables that do not match the template', function (array $values, string $message): void {
    expect(fn () => app(EmailTemplateRenderer::class)->render(orderTemplate(), $values, 'App'))->toThrow(InvalidEmailVariables::class, $message);
})->with([
    'missing' => [['numero' => 1, 'cliente' => 'Ana'], 'needs the variables: link'],
    'unknown' => [['numero' => 1, 'cliente' => 'Ana', 'link' => 'https://x.int', 'extra' => 'x'], 'does not declare the variables: extra'],
    'wrong type' => [['numero' => '1', 'cliente' => 'Ana', 'link' => 'https://x.int'], '"numero" of template "pedido-confirmado" must be a number'],
    'javascript url' => [['numero' => 1, 'cliente' => 'Ana', 'link' => 'javascript:alert(1)'], 'must be an http or https address'],
]);
