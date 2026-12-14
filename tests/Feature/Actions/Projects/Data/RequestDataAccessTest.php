<?php

declare(strict_types=1);

use App\Actions\Projects\Data\RequestDataAccess;
use App\Enums\GrantStatus;
use App\Enums\SourceAccess;
use App\Exceptions\HouseData\DataSourceAccessMismatch;
use App\Exceptions\HouseData\DataSourceUnavailable;
use App\Models\DataGrant;
use App\Models\Dataset;
use App\Models\DbConnection;
use App\Models\NamedQuery;
use App\Models\User;

it('opens a pending request of the person for a restricted dataset', function (): void {
    $owner = User::factory()->create();
    $dataset = Dataset::factory()->create();

    $grant = app(RequestDataAccess::class)->handle($owner, $dataset, 'Mostrar o catálogo');

    expect($grant->refresh())
        ->status->toBe(GrantStatus::Pending)
        ->user_id->toBe($owner->id)
        ->grantable_type->toBe('dataset')
        ->grantable_id->toBe($dataset->id)
        ->reason->toBe('Mostrar o catálogo');
});

it('reopens a rejected request instead of duplicating it', function (): void {
    $owner = User::factory()->create();
    $query = NamedQuery::factory()->create();
    $rejected = DataGrant::factory()->rejected()->for($owner)->for($query, 'grantable')->create();

    $grant = app(RequestDataAccess::class)->handle($owner, $query, 'De novo');

    expect($grant->id)->toBe($rejected->id)
        ->and($grant->refresh()->status)->toBe(GrantStatus::Pending)
        ->and($grant->decided_at)->toBeNull()
        ->and(DataGrant::query()->count())->toBe(1);
});

it('keeps an approved grant as it is', function (): void {
    $approved = DataGrant::factory()->approved()->create();

    $grant = app(RequestDataAccess::class)->handle($approved->user, $approved->grantable, 'x');

    expect($grant->refresh()->status)->toBe(GrantStatus::Approved);
});

it('refuses a source that needs no request', function (SourceAccess $access): void {
    expect(fn () => app(RequestDataAccess::class)->handle(User::factory()->create(), Dataset::factory()->access($access)->create(), 'x'))
        ->toThrow(DataSourceAccessMismatch::class);
})->with([SourceAccess::Free, SourceAccess::Open]);

it('refuses inactive sources and sources on an inactive connection', function (Closure $source): void {
    expect(fn () => app(RequestDataAccess::class)->handle(User::factory()->create(), $source(), 'x'))
        ->toThrow(DataSourceUnavailable::class);
})->with([
    'inactive source' => [fn (): Dataset => Dataset::factory()->create(['is_active' => false])],
    'inactive connection' => [fn (): Dataset => Dataset::factory()->for(DbConnection::factory()->inactive(), 'connection')->create()],
]);
