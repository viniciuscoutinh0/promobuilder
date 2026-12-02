<?php

declare(strict_types=1);

use App\Actions\Projects\StartProjectFromPrompt;
use App\Enums\MessageRole;
use App\Enums\ProjectFileStatus;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Exceptions\Skills\SkillNotAvailable;
use App\Jobs\BuildVersionJob;
use App\Jobs\GenerateChangeJob;
use App\Models\AgentSkill;
use App\Models\Project;
use App\Models\TokenUsage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    config()->set('promobuilder.workspaces_path', $this->path = sys_get_temp_dir().'/promobuilder-tests-'.uniqid());
    Queue::fake([BuildVersionJob::class, GenerateChangeJob::class]);
});

afterEach(function (): void {
    File::deleteDirectory($this->path);
});

it('creates the project named after the request and queues the request', function (): void {
    $user = User::factory()->creator()->create();

    $started = app(StartProjectFromPrompt::class)->handle($user, 'Quero um app de controle de trocas nas lojas', planMode: true);

    expect($started->queued)->toBeTrue()
        ->and($started->project->name)->toBe('Controle de trocas nas lojas')
        ->and($started->project->messages()->where('role', 'user')->sole()->plan_mode)->toBeTrue();
    Queue::assertPushed(GenerateChangeJob::class);
});

it('creates nothing when the daily quota is spent', function (): void {
    $user = User::factory()->creator()->create(['daily_token_limit' => 10]);
    TokenUsage::factory()->for($user)->create(['input_tokens' => 10]);

    expect(fn () => app(StartProjectFromPrompt::class)->handle($user, 'Algo', planMode: false))
        ->toThrow(DailyQuotaExceeded::class);
    expect(Project::query()->count())->toBe(0);
    Queue::assertNotPushed(GenerateChangeJob::class);
});

it('tags the first request with the chosen skills', function (): void {
    $user = User::factory()->creator()->create();
    $skill = AgentSkill::factory()->create();

    $started = app(StartProjectFromPrompt::class)->handle($user, 'Quero um app de trocas', planMode: false, skills: [$skill->id]);

    expect($started->project->messages()->where('role', 'user')->sole()->skills)->toBe([$skill->id]);
});

it('creates nothing when a chosen skill is not available', function (): void {
    $user = User::factory()->creator()->create();

    expect(fn () => app(StartProjectFromPrompt::class)->handle($user, 'Algo', planMode: false, skills: [AgentSkill::factory()->inactive()->create()->id]))
        ->toThrow(SkillNotAvailable::class);
    expect(Project::query()->count())->toBe(0);
});

it('keeps the attached files in the new project, reads them and attaches them to the first request', function (): void {
    Storage::fake('local');
    $user = User::factory()->creator()->create();
    $csv = UploadedFile::fake()->createWithContent('lojas.csv', "loja,meta\nCentro,1000\n");

    $started = app(StartProjectFromPrompt::class)->handle($user, 'Painel de metas com a planilha', planMode: false, uploads: [$csv]);

    $file = $started->project->files()->sole();
    expect($file->status)->toBe(ProjectFileStatus::Ready)
        ->and($file->content)->toContain('| Centro | 1000 |')
        ->and($started->refusals)->toBe([])
        ->and($started->project->messages()->where('role', MessageRole::User->value)->sole()->attachments)->toBe([$file->id]);
});

it('creates the project and reports a file it could not keep', function (): void {
    Storage::fake('local');
    file_put_contents($path = sys_get_temp_dir().'/'.uniqid().'.png', 'só texto');

    $started = app(StartProjectFromPrompt::class)->handle(User::factory()->creator()->create(), 'Um app', planMode: false, uploads: [new UploadedFile($path, 'tela.png', null, null, true)]);

    expect($started->refusals)->toBe(['tela.png: o conteúdo não corresponde à extensão do arquivo.'])
        ->and($started->project->files()->count())->toBe(0);
});
