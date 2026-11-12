<?php

use App\Actions\Preview\ExchangePreviewCode;
use App\Actions\Preview\IssuePreviewCode;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
 |--------------------------------------------------------------------------
 | Test Case
 |--------------------------------------------------------------------------
 |
 | The closure you provide to your test functions is always bound to a specific PHPUnit test
 | case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
 | need to change it using the "pest()" function to bind different classes or traits.
 |
 */

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/*
 |--------------------------------------------------------------------------
 | Expectations
 |--------------------------------------------------------------------------
 |
 | When you're writing tests, you often need to check that values meet certain conditions. The
 | "expect()" function gives you access to a set of "expectations" methods that you can use
 | to assert different things. Of course, you may extend the Expectation API at any time.
 |
 */

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
 |--------------------------------------------------------------------------
 | Functions
 |--------------------------------------------------------------------------
 |
 | While Pest is very powerful out-of-the-box, you may have some testing code specific to your
 | project that you don't want to repeat in every file. Here you can also expose helpers as
 | global functions to help you to reduce the number of lines of code in your test files.
 |
 */

function something()
{
    // ..
}

/**
 * A SQLite file standing in for a house SQL Server database: products and sales tables.
 */
function houseSqlite(): string
{
    $path = tempnam(sys_get_temp_dir(), 'house-').'.sqlite';
    $pdo = new PDO('sqlite:'.$path);
    $pdo->exec('create table produtos (id integer primary key, nome text, preco numeric, ativo integer, custo numeric)');
    $pdo->exec('create view produtos_ativos as select id, nome from produtos where ativo = 1');
    $pdo->exec('create table vendas (id integer primary key, loja integer, total numeric, dia text)');
    $pdo->exec("insert into produtos (id, nome, preco, ativo, custo) values (1, 'Dipirona', 9.9, 1, 3), (2, 'Vitamina C', 25.5, 1, 10), (3, 'Protetor', 59.9, 0, 30), (4, 'Dorflex', 14.5, 1, 5)");
    $pdo->exec("insert into vendas (loja, total, dia) values (1, 100, '2026-11-01'), (1, 50, '2026-11-02'), (2, 70, '2026-11-01')");

    return $path;
}

/**
 * Preview session for $user on $project, as the browser would hold it after /__pb/auth.
 */
function previewToken(Project $project, ?User $user = null): string
{
    $code = app(IssuePreviewCode::class)->handle($project, $user ?? $project->owner);

    return app(ExchangePreviewCode::class)->handle($project, $code);
}

function apiUrl(Project $project, string $path): string
{
    return "http://{$project->public_id}.preview.test/_api{$path}";
}

/**
 * Request builder acting as the app's own page, signed in through the preview.
 */
function asApp(Project $project, ?User $user = null): TestCase
{
    return test()->withCredentials()->withUnencryptedCookie('pb_preview', previewToken($project, $user))
        ->withHeaders(['X-PromoBuilder' => '1', 'Accept' => 'application/json']);
}
