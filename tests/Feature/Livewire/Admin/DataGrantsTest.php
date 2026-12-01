<?php

declare(strict_types=1);

use App\Enums\GrantStatus;
use App\Livewire\Admin\DataGrants;
use App\Models\Dataset;
use App\Models\ProjectDataGrant;
use App\Models\User;
use Livewire\Livewire;

it('lists requests and decides them', function (): void {
    $grant = ProjectDataGrant::factory()->create([
        'reason' => 'Mostrar catálogo',
        'grantable_id' => Dataset::factory()->create(['label' => 'Produtos ativos'])->id,
    ]);
    $other = ProjectDataGrant::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(DataGrants::class)
        ->assertSee('Produtos ativos')
        ->assertSee('Mostrar catálogo')
        ->assertSee($grant->project->name)
        ->call('approve', $grant->id)
        ->call('reject', $other->id);

    expect($grant->refresh()->status)->toBe(GrantStatus::Approved)
        ->and($other->refresh()->status)->toBe(GrantStatus::Rejected);
});

it('filters by status', function (): void {
    ProjectDataGrant::factory()->create(['reason' => 'pendente aqui']);
    ProjectDataGrant::factory()->approved()->create(['reason' => 'aprovado aqui']);

    Livewire::actingAs(User::factory()->admin()->create())->test(DataGrants::class)
        ->assertSee('pendente aqui')
        ->assertDontSee('aprovado aqui')
        ->set('filters.status', 'approved')
        ->assertSee('aprovado aqui')
        ->assertDontSee('pendente aqui');
});

it('is only reachable by admins', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.grants'))->assertForbidden();
});
