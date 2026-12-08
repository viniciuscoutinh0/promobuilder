<?php

declare(strict_types=1);

use App\Exceptions\Auth\EntraNotConfigured;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

it('shows the login page to guests', function (): void {
    $this->get(route('login'))->assertOk()->assertSee('Entrar com Microsoft');
});

it('shows a failed sign in with the way out', function (): void {
    $this->withSession(['error' => 'Não foi possível entrar com a Microsoft. Tente novamente.'])
        ->get(route('login'))
        ->assertSee('Não foi possível entrar com a Microsoft. Tente novamente.')
        ->assertSee('Se o erro continuar, fale com a TI.');
});

it('redirects guests from private pages to the login page', function (): void {
    $this->get(route('projects.index'))->assertRedirect(route('login'));
});

it('sends the user to Microsoft', function (): void {
    config()->set('services.azure.tenant', 'tenant-id');
    Socialite::shouldReceive('driver->redirect')->andReturn(redirect('https://login.microsoftonline.com/fake'));

    $this->get(route('auth.microsoft.redirect'))->assertRedirect('https://login.microsoftonline.com/fake');
});

it('refuses to log in when the tenant is not configured', function (): void {
    config()->set('services.azure.tenant', null);

    $this->withoutExceptionHandling();

    expect(fn () => $this->get(route('auth.microsoft.redirect')))->toThrow(EntraNotConfigured::class);
});

it('logs the user in after the Microsoft callback', function (): void {
    $entraUser = (new SocialiteUser)->map([
        'id' => 'oid-42',
        'name' => 'Bruno Alves',
        'email' => 'bruno@promofarma.com.br',
    ])->setRaw(['userPrincipalName' => 'bruno@promofarma.com.br']);
    Socialite::shouldReceive('driver->user')->andReturn($entraUser);

    $this->get(route('auth.microsoft.callback'))->assertRedirect(route('projects.index'));

    $this->assertAuthenticatedAs(User::query()->where('entra_object_id', 'oid-42')->sole());
});

it('falls back to the principal name when Entra sends no email', function (): void {
    $entraUser = (new SocialiteUser)->map(['id' => 'oid-43', 'name' => 'Carla', 'email' => null])
        ->setRaw(['userPrincipalName' => 'carla@promofarma.com.br']);
    Socialite::shouldReceive('driver->user')->andReturn($entraUser);

    $this->get(route('auth.microsoft.callback'));

    expect(User::query()->where('entra_object_id', 'oid-43')->value('email'))->toBe('carla@promofarma.com.br');
});

it('returns to the login page when the callback fails', function (): void {
    Socialite::shouldReceive('driver->user')->andThrow(new InvalidArgumentException('state mismatch'));

    $this->get(route('auth.microsoft.callback'))->assertRedirect(route('login'));

    $this->assertGuest();
});

it('logs the user out', function (): void {
    $this->actingAs(User::factory()->create())->post(route('logout'))->assertRedirect(route('login'));

    $this->assertGuest();
});

it('offers a development login only when enabled in the local environment', function (): void {
    $user = User::factory()->create();

    $this->get('/dev/login/'.$user->id)->assertNotFound();
    $this->assertGuest();
});

it('reads the profile and the manager of the person from Entra', function (): void {
    $entraUser = (new SocialiteUser)->map(['id' => 'oid-44', 'name' => 'Dani', 'email' => 'dani@promofarma.com.br'])
        ->setRaw(['userPrincipalName' => 'dani@promofarma.com.br', 'department' => 'Compras', 'jobTitle' => 'Analista', 'officeLocation' => 'Matriz'])
        ->setToken('graph-token');
    Socialite::shouldReceive('driver->user')->andReturn($entraUser);
    Http::fake(['graph.microsoft.com/v1.0/me/manager*' => Http::response(['mail' => 'Bia@Promofarma.com.br', 'userPrincipalName' => 'bia@promofarma.com.br'])]);

    $this->get(route('auth.microsoft.callback'))->assertRedirect(route('projects.index'));

    $user = User::query()->where('entra_object_id', 'oid-44')->sole();
    expect($user->department)->toBe('Compras')
        ->and($user->job_title)->toBe('Analista')
        ->and($user->office_location)->toBe('Matriz')
        ->and($user->manager_email)->toBe('bia@promofarma.com.br');
    Http::assertSent(fn ($request): bool => $request->hasHeader('Authorization', 'Bearer graph-token'));
});

it('clears the manager when Entra has none, and keeps the known one when Graph does not answer', function (int $status, ?string $manager): void {
    User::factory()->create(['entra_object_id' => 'oid-45', 'manager_email' => 'chefe@promofarma.com.br']);
    $entraUser = (new SocialiteUser)->map(['id' => 'oid-45', 'name' => 'Edu', 'email' => 'edu@promofarma.com.br'])
        ->setRaw(['userPrincipalName' => 'edu@promofarma.com.br'])
        ->setToken('graph-token');
    Socialite::shouldReceive('driver->user')->andReturn($entraUser);
    Http::fake(['graph.microsoft.com/*' => Http::response(['error' => ['code' => 'x']], $status)]);

    $this->get(route('auth.microsoft.callback'))->assertRedirect(route('projects.index'));

    $user = User::query()->where('entra_object_id', 'oid-45')->sole();
    expect($user->manager_email)->toBe($manager)->and($user->department)->toBeNull();
})->with([
    'no manager' => [404, null],
    'Graph down' => [500, 'chefe@promofarma.com.br'],
]);
