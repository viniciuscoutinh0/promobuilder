<?php

declare(strict_types=1);

use App\Enums\GrantStatus;
use App\Enums\SourceAccess;
use App\Livewire\Projects\DataRequest;
use App\Models\DataGrant;
use App\Models\Dataset;
use App\Models\User;
use Livewire\Livewire;

it('sends the request of the signed-in person and tells the lists', function (): void {
    $user = User::factory()->create();
    $dataset = Dataset::factory()->create(['label' => 'Produtos']);

    Livewire::actingAs($user)->test(DataRequest::class)
        ->dispatch('request-data-access', type: 'dataset', id: $dataset->id)
        ->assertSee('Pedir acesso: Produtos')
        ->set('reason', 'Listar produtos no app')
        ->call('request')
        ->assertHasNoErrors()
        ->assertDispatched(DataRequest::CHANGED);

    expect(DataGrant::query()->sole())
        ->user_id->toBe($user->id)
        ->status->toBe(GrantStatus::Pending);
});

it('requires a reason', function (): void {
    Livewire::actingAs(User::factory()->create())->test(DataRequest::class)
        ->dispatch('request-data-access', type: 'dataset', id: Dataset::factory()->create()->id)
        ->call('request')
        ->assertHasErrors(['reason']);
});

it('refuses a source that needs no request', function (): void {
    Livewire::actingAs(User::factory()->create())->test(DataRequest::class)
        ->dispatch('request-data-access', type: 'dataset', id: Dataset::factory()->access(SourceAccess::Free)->create()->id)
        ->set('reason', 'Listar produtos')
        ->call('request')
        ->assertNotDispatched(DataRequest::CHANGED);

    expect(DataGrant::query()->count())->toBe(0);
});
