<?php

declare(strict_types=1);

use App\Enums\EmailVariableType;
use App\Exceptions\Emails\InvalidEmailTemplate;
use App\Services\Emails\EmailTemplateCompiler;

function emailTemplateFiles(string $html = '<p>Pedido {{ numero }} de {{cliente}}</p>', ?array $definition = null, string $name = 'pedido-confirmado'): array
{
    return [
        "{$name}.html" => $html,
        "{$name}.json" => json_encode($definition ?? ['subject' => 'Pedido {{numero}}', 'variables' => ['numero' => 'string', 'cliente' => 'string']]),
    ];
}

it('compiles each pair into a template with its subject and typed variables', function (): void {
    $templates = app(EmailTemplateCompiler::class)->compile(emailTemplateFiles());

    expect($templates)->toHaveKey('pedido-confirmado')
        ->and($templates['pedido-confirmado'])
        ->subject->toBe('Pedido {{numero}}')
        ->variables->toBe(['numero' => EmailVariableType::String, 'cliente' => EmailVariableType::String])
        ->html->toBe('<p>Pedido {{numero}} de {{cliente}}</p>');
});

it('compiles a project without templates to none', function (): void {
    expect(app(EmailTemplateCompiler::class)->compile([]))->toBe([]);
});

it('strips what could run code, load pages or collect input', function (): void {
    $html = '<p onclick="steal()">Oi</p><script>alert(1)</script><form action="/x"><input name="senha"></form>'
        .'<iframe src="https://x"></iframe><a href="javascript:alert(1)">link</a><img src="https://cdn/logo.png" onerror="x()">'
        .'<div style="background:url(javascript:x)">ok</div>';

    $sanitized = app(EmailTemplateCompiler::class)->compile(emailTemplateFiles($html, ['subject' => 'Oi']))['pedido-confirmado']->html;

    expect($sanitized)
        ->toContain('<p>Oi</p>')
        ->toContain('<a>link</a>')
        ->toContain('<img src="https://cdn/logo.png">')
        ->toContain('<div>ok</div>')
        ->not->toContain('script')
        ->not->toContain('<form')
        ->not->toContain('<input')
        ->not->toContain('iframe')
        ->not->toContain('onclick')
        ->not->toContain('onerror')
        ->not->toContain('javascript');
});

it('keeps a url variable inside a link', function (): void {
    $html = '<a href="{{link}}">Abrir pedido</a>';

    $template = app(EmailTemplateCompiler::class)->compile(emailTemplateFiles($html, ['subject' => 'Pedido', 'variables' => ['link' => 'url']]))['pedido-confirmado'];

    expect($template->html)->toBe('<a href="{{link}}">Abrir pedido</a>');
});

it('refuses what the build must not freeze', function (array $files, string $message): void {
    expect(fn () => app(EmailTemplateCompiler::class)->compile($files))->toThrow(InvalidEmailTemplate::class, $message);
})->with([
    'html without json' => [['aviso.html' => '<p>Oi</p>'], 'emails/aviso.json: missing'],
    'json without html' => [['aviso.json' => '{"subject":"Oi"}'], 'emails/aviso.html: missing'],
    'name not kebab-case' => [emailTemplateFiles(name: 'Pedido_Novo'), 'kebab-case'],
    'invalid json' => [['aviso.html' => '<p>Oi</p>', 'aviso.json' => '{subject'], 'invalid JSON'],
    'no subject' => [emailTemplateFiles(definition: ['variables' => []]), 'subject must be one line'],
    'unknown type' => [emailTemplateFiles(definition: ['subject' => 'Oi', 'variables' => ['numero' => 'date', 'cliente' => 'string']]), 'unknown type'],
    'undeclared in html' => [emailTemplateFiles(definition: ['subject' => 'Oi', 'variables' => ['numero' => 'string']]), '{{cliente}} is not declared'],
    'undeclared in subject' => [emailTemplateFiles('<p>Oi</p>', ['subject' => 'Oi {{nome}}']), 'pedido-confirmado.json: {{nome}} is not declared'],
    'logic' => [emailTemplateFiles('<p>{{#if pago}}Pago{{/if}}</p>', ['subject' => 'Oi']), 'Templates have no logic'],
    'string in a link' => [emailTemplateFiles('<a href="{{link}}">x</a>', ['subject' => 'Oi', 'variables' => ['link' => 'string']]), 'must be declared as "url"'],
    'empty html' => [emailTemplateFiles(' ', ['subject' => 'Oi']), 'empty'],
]);
