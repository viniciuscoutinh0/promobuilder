<?php

declare(strict_types=1);

use App\Actions\Projects\StartProjectFromPrompt;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Jobs\BuildVersionJob;
use App\Jobs\GenerateChangeJob;
use App\Models\Project;
use App\Models\TokenUsage;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;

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
