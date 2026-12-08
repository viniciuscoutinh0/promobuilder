<?php

declare(strict_types=1);

use App\Actions\Auth\SyncEntraUser;
use App\Data\Auth\EntraManagerData;
use App\Data\Auth\EntraUserData;
use App\Enums\NakanoTransactionKind;
use App\Enums\ProjectRole;
use App\Models\NakanoSettings;
use App\Models\ProjectInvitation;
use App\Models\ProjectMember;
use App\Models\User;

it('creates a user who may create projects, but is no admin, on the first login', function (): void {
    $user = app(SyncEntraUser::class)->handle(new EntraUserData('oid-1', 'Ana Souza', 'ana@promofarma.com.br'));

    expect($user->entra_object_id)->toBe('oid-1')
        ->and($user->name)->toBe('Ana Souza')
        ->and($user->email)->toBe('ana@promofarma.com.br')
        ->and($user->is_admin)->toBeFalse()
        ->and($user->can_create_projects)->toBeTrue()
        ->and($user->password)->toBeNull();
});

it('keeps what the admin set for a known user', function (): void {
    User::factory()->create(['entra_object_id' => 'oid-1', 'can_create_projects' => false]);

    $user = app(SyncEntraUser::class)->handle(new EntraUserData('oid-1', 'Ana Souza', 'ana@promofarma.com.br'));

    expect($user->can_create_projects)->toBeFalse();
});

it('updates name and email of a known Entra user', function (): void {
    $existing = User::factory()->create(['entra_object_id' => 'oid-1', 'email' => 'old@promofarma.com.br']);

    $user = app(SyncEntraUser::class)->handle(new EntraUserData('oid-1', 'Ana Lima', 'ana@promofarma.com.br'));

    expect($user->id)->toBe($existing->id)
        ->and($user->name)->toBe('Ana Lima')
        ->and($user->email)->toBe('ana@promofarma.com.br');
});

it('links an existing user with the same email that has no Entra id yet', function (): void {
    $existing = User::factory()->admin()->create(['entra_object_id' => null, 'email' => 'Ana@Promofarma.com.br']);

    $user = app(SyncEntraUser::class)->handle(new EntraUserData('oid-9', 'Ana', 'ana@promofarma.com.br'));

    expect($user->id)->toBe($existing->id)
        ->and($user->entra_object_id)->toBe('oid-9')
        ->and($user->is_admin)->toBeTrue();
});

it('gives a new person the initial nakanos once', function (): void {
    NakanoSettings::current()->update(['initial_nakanos' => 500]);

    $user = app(SyncEntraUser::class)->handle(new EntraUserData('oid-1', 'Ana Souza', 'ana@promofarma.com.br'));
    app(SyncEntraUser::class)->handle(new EntraUserData('oid-1', 'Ana Souza', 'ana@promofarma.com.br'));

    expect($user->refresh()->nakanos)->toBe(500)
        ->and($user->nakanoTransactions()->sole()->kind)->toBe(NakanoTransactionKind::Initial);
});

it('turns the pending invitations of the email signing in into memberships', function (): void {
    $invited = ProjectInvitation::factory()->viewer()->create(['email' => 'bia@promofarma.com.br']);
    $other = ProjectInvitation::factory()->create(['email' => 'caio@promofarma.com.br']);

    $user = app(SyncEntraUser::class)->handle(new EntraUserData('oid-2', 'Bia Lima', 'bia@promofarma.com.br'));

    expect($user->can('view', $invited->project))->toBeTrue()
        ->and($user->can('update', $invited->project))->toBeFalse()
        ->and(ProjectInvitation::query()->pluck('id')->all())->toBe([$other->id]);
});

it('keeps the role of someone already a member and matches the invitation whatever the case of the email', function (): void {
    $user = User::factory()->create(['entra_object_id' => 'oid-3', 'email' => 'bia@promofarma.com.br']);
    $member = ProjectMember::factory()->create(['user_id' => $user->id]);
    ProjectInvitation::factory()->viewer()->for($member->project)->create(['email' => 'BIA@promofarma.com.br']);

    app(SyncEntraUser::class)->handle(new EntraUserData('oid-3', 'Bia Lima', 'bia@promofarma.com.br'));

    expect($member->refresh()->role)->toBe(ProjectRole::Editor)
        ->and(ProjectInvitation::query()->exists())->toBeFalse();
});

it('keeps the profile from Entra up to date on every login', function (): void {
    $sync = app(SyncEntraUser::class);

    $sync->handle(new EntraUserData('oid-1', 'Ana Souza', 'ana@promofarma.com.br', 'Compras', 'Analista', 'Matriz', EntraManagerData::known('bia@promofarma.com.br')));
    $user = $sync->handle(new EntraUserData('oid-1', 'Ana Souza', 'ana@promofarma.com.br', 'Financeiro', null, null, EntraManagerData::known(null)));

    expect($user->department)->toBe('Financeiro')
        ->and($user->job_title)->toBeNull()
        ->and($user->office_location)->toBeNull()
        ->and($user->manager_email)->toBeNull();
});
