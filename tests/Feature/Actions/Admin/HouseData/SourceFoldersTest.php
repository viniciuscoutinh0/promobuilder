<?php

declare(strict_types=1);

use App\Actions\Admin\HouseData\CreateSourceFolder;
use App\Actions\Admin\HouseData\DeleteSourceFolder;
use App\Actions\Admin\HouseData\MoveSourceToFolder;
use App\Enums\GrantableKind;
use App\Models\Dataset;
use App\Models\NamedQuery;
use App\Models\SourceFolder;

it('creates an empty folder for one kind of source', function (): void {
    app(CreateSourceFolder::class)->handle(GrantableKind::Dataset, 'Vendas');

    expect(SourceFolder::query()->sole())
        ->kind->toBe(GrantableKind::Dataset)
        ->name->toBe('Vendas');
});

it('moves a source into a folder, creating the folder when it is new', function (): void {
    $dataset = Dataset::factory()->create();

    app(MoveSourceToFolder::class)->handle($dataset, 'CRM');

    expect($dataset->refresh()->folder)->toBe('CRM')
        ->and(SourceFolder::query()->where('kind', GrantableKind::Dataset)->pluck('name')->all())->toBe(['CRM']);
});

it('moves a source back to the root', function (): void {
    $query = NamedQuery::factory()->inFolder('CRM')->create();

    app(MoveSourceToFolder::class)->handle($query, null);

    expect($query->refresh()->folder)->toBeNull()
        ->and(SourceFolder::query()->count())->toBe(1);
});

it('deletes a folder and leaves its sources at the root', function (): void {
    $inside = Dataset::factory()->inFolder('CRM')->create();
    $sameNameOtherKind = NamedQuery::factory()->inFolder('CRM')->create();

    app(DeleteSourceFolder::class)->handle(GrantableKind::Dataset, 'CRM');

    expect($inside->refresh()->folder)->toBeNull()
        ->and($sameNameOtherKind->refresh()->folder)->toBe('CRM')
        ->and(SourceFolder::query()->where('kind', GrantableKind::NamedQuery)->count())->toBe(1)
        ->and(SourceFolder::query()->where('kind', GrantableKind::Dataset)->count())->toBe(0);
});

it('reuses a folder whose name differs only in case or spaces', function (): void {
    $folder = app(CreateSourceFolder::class)->handle(GrantableKind::Dataset, 'Vendas');

    expect(app(CreateSourceFolder::class)->handle(GrantableKind::Dataset, ' vendas '))->id->toBe($folder->id)
        ->and(SourceFolder::query()->count())->toBe(1);
});

it('files a moved source under the existing spelling of its folder', function (): void {
    SourceFolder::factory()->create(['name' => 'CRM']);
    $dataset = Dataset::factory()->create();

    app(MoveSourceToFolder::class)->handle($dataset, 'crm');

    expect($dataset->refresh()->folder)->toBe('CRM');
});
