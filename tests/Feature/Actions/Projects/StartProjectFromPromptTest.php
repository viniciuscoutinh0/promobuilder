<?php

declare(strict_types=1);

use App\Actions\Projects\StartProjectFromPrompt;
use App\Enums\MessageRole;
use App\Enums\ProjectFileStatus;
use App\Enums\ProjectKind;
use App\Enums\SourceAccess;
use App\Exceptions\Chat\NakanosExhausted;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Jobs\BuildVersionJob;
use App\Jobs\GenerateChangeJob;
use App\Models\AgentSkill;
use App\Models\Dataset;
use App\Models\Project;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

usesTemporaryWorkspaces();

beforeEach(function (): void {
    Queue::fake([BuildVersionJob::class, GenerateChangeJob::class]);
});

it('creates the project named after the request and queues the request', function (): void {
    $user = User::factory()->creator()->create();

    $started = app(StartProjectFromPrompt::class)->handle($user, ProjectKind::App, 'Quero um app de controle de trocas nas lojas', planMode: true);

    expect($started->queued)->toBeTrue()
        ->and($started->project->name)->toBe('Controle de trocas nas lojas')
        ->and($started->project->messages()->where('role', 'user')->sole()->plan_mode)->toBeTrue();
    Queue::assertPushed(GenerateChangeJob::class);
});

it('creates nothing when the person has no nakanos', function (): void {
    $user = User::factory()->creator()->create(['nakanos' => 0]);

    expect(fn () => app(StartProjectFromPrompt::class)->handle($user, ProjectKind::App, 'Algo', planMode: false))
        ->toThrow(NakanosExhausted::class);
    expect(Project::query()->count())->toBe(0);
    Queue::assertNotPushed(GenerateChangeJob::class);
});

it('tags the first request with the chosen skills', function (): void {
    $user = User::factory()->creator()->create();
    $skill = AgentSkill::factory()->create();

    $started = app(StartProjectFromPrompt::class)->handle($user, ProjectKind::App, 'Quero um app de trocas', planMode: false, skills: [$skill->id]);

    expect($started->project->messages()->where('role', 'user')->sole()->skills)->toBe([$skill->id]);
});

it('creates nothing when a chosen skill is not available', function (): void {
    $user = User::factory()->creator()->create();

    expect(fn () => app(StartProjectFromPrompt::class)->handle($user, ProjectKind::App, 'Algo', planMode: false, skills: [AgentSkill::factory()->inactive()->create()->id]))
        ->toThrow(SkillNotAvailable::class);
    expect(Project::query()->count())->toBe(0);
});

it('keeps the attached files in the new project, reads them and attaches them to the first request', function (): void {
    Storage::fake('local');
    $user = User::factory()->creator()->create();
    $csv = UploadedFile::fake()->createWithContent('lojas.csv', "loja,meta\nCentro,1000\n");

    $started = app(StartProjectFromPrompt::class)->handle($user, ProjectKind::App, 'Painel de metas com a planilha', planMode: false, uploads: [$csv]);

    $file = $started->project->files()->sole();
    expect($file->status)->toBe(ProjectFileStatus::Ready)
        ->and($file->content)->toContain('| Centro | 1000 |')
        ->and($started->refusals)->toBe([])
        ->and($started->project->messages()->where('role', MessageRole::User->value)->sole()->attachments)->toBe([$file->id]);
});

it('creates the project and reports a file it could not keep', function (): void {
    Storage::fake('local');
    file_put_contents($path = temporaryFile('upload-'), 'só texto');

    $started = app(StartProjectFromPrompt::class)->handle(User::factory()->creator()->create(), ProjectKind::App, 'Um app', planMode: false, uploads: [new UploadedFile($path, 'tela.png', null, null, true)]);

    expect($started->refusals)->toHaveCount(1)
        ->and($started->refusals[0])->toStartWith('tela.png')
        ->and($started->project->files()->count())->toBe(0);
});

it('creates the project of the chosen kind', function (): void {
    $user = User::factory()->creator()->create();

    $started = app(StartProjectFromPrompt::class)->handle($user, ProjectKind::Deck, 'Resultado semanal de vendas', planMode: true);

    expect($started->project->kind)->toBe(ProjectKind::Deck);
});

it('adds the tagged free company data and reports a source that is no longer free', function (): void {
    $user = User::factory()->creator()->create();
    $free = Dataset::factory()->access(SourceAccess::Free)->create();
    $restricted = Dataset::factory()->create(['label' => 'Vendas']);

    $started = app(StartProjectFromPrompt::class)->handle($user, ProjectKind::App, 'Quero um app', planMode: false, dataSources: [$free, $restricted]);

    expect(Dataset::query()->usableBy($started->project)->pluck('id')->all())->toBe([$free->id])
        ->and($started->refusals)->toBe(['Vendas não pôde entrar no projeto.']);
});

it('makes a deck from an app the person edits, reading the app\'s data', function (): void {
    $user = User::factory()->creator()->create();
    $app = Project::factory()->create(['owner_id' => $user->id]);

    $started = app(StartProjectFromPrompt::class)->handle($user, ProjectKind::Deck, 'Resultado dos pedidos', planMode: true, sourceApp: $app);

    expect($started->project->kind)->toBe(ProjectKind::Deck)
        ->and($started->project->source_app_id)->toBe($app->id);
});

it('creates nothing from an app the person does not edit, or from a deck, or as an app', function (Closure $sourceApp, ProjectKind $kind): void {
    $user = User::factory()->creator()->create();
    $source = $sourceApp($user);

    expect(fn () => app(StartProjectFromPrompt::class)->handle($user, $kind, 'Resultado', planMode: false, sourceApp: $source))
        ->toThrow(AuthorizationException::class);
    expect(Project::query()->count())->toBe(1);
})->with([
    'another person\'s app' => [fn (User $user): Project => Project::factory()->create(), ProjectKind::Deck],
    'a deck' => [fn (User $user): Project => Project::factory()->deck()->create(['owner_id' => $user->id]), ProjectKind::Deck],
    'an app from an app' => [fn (User $user): Project => Project::factory()->create(['owner_id' => $user->id]), ProjectKind::App],
]);
