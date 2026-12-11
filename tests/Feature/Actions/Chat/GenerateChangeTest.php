<?php

declare(strict_types=1);

use App\Actions\Chat\CancelGeneration;
use App\Actions\Chat\GenerateChange;
use App\Actions\Versions\RecordVersion;
use App\Ai\Agents\CodeAgent;
use App\Ai\Tools\LoadSkill;
use App\Enums\MessageKind;
use App\Enums\MessageStatus;
use App\Enums\SpecDraftState;
use App\Enums\VersionSource;
use App\Events\GenerationUpdated;
use App\Exceptions\Workspace\InvalidWorkspacePath;
use App\Jobs\BuildVersionJob;
use App\Models\AgentSkill;
use App\Models\AgentSkillReference;
use App\Models\AiModel;
use App\Models\AiSettings;
use App\Models\Message;
use App\Models\NakanoTransaction;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\Version;
use App\Services\Workspace\ProjectWorkspace;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\TextResponse;

usesTemporaryWorkspaces();
usesConfiguredAi();

beforeEach(function (): void {
    Queue::fake([BuildVersionJob::class]);
    Event::fake([GenerationUpdated::class]);

    $this->project = Project::factory()->create();
    app(ProjectWorkspace::class)->initialize($this->project);
    $this->prompt = Message::factory()->for($this->project)->create([
        'user_id' => $this->project->owner_id,
        'content' => 'Crie a página Sobre',
    ]);
    $this->answer = Message::factory()->for($this->project)->pending()->create();
});

it('runs the agent, commits its edits as a new version and stores the answer', function (): void {
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/pages/About.tsx', 'content' => 'export default () => null;']),
        'Criei a página Sobre.',
    ]);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    $this->answer->refresh();
    $version = $this->project->versions()->sole();
    expect($this->answer->status)->toBe(MessageStatus::Completed)
        ->and($this->answer->content)->toContain('Criei a página Sobre.')
        ->and($version->source)->toBe(VersionSource::Chat)
        ->and($version->message_id)->toBe($this->answer->id)
        ->and($version->summary)->toBe('Crie a página Sobre')
        ->and(app(ProjectWorkspace::class)->readFile($this->project, 'src/pages/About.tsx'))->toBe('export default () => null;');
    Queue::assertPushed(BuildVersionJob::class);
    Event::assertDispatched(GenerationUpdated::class);
    CodeAgent::assertPrompted('Crie a página Sobre');
});

it('records how many model steps and tool calls the answer took', function (): void {
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/pages/About.tsx', 'content' => 'export default () => null;']),
        new ToolCall('call_2', 'read_file', ['path' => 'src/pages/About.tsx']),
        'Criei a página Sobre.',
    ]);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    expect($this->answer->refresh()->steps)->toBe(3)
        ->and($this->answer->tool_calls)->toBe(2);
});

it('stores a round of questions and stops before another model step', function (): void {
    CodeAgent::fake([
        new ToolCall('call_1', 'ask_questions', ['questions' => [[
            'title' => 'Quem usa o app?',
            'type' => 'single',
            'options' => [
                ['label' => 'A equipe da loja', 'description' => 'Só funcionários.', 'recommended' => true],
                ['label' => 'Toda a empresa', 'description' => 'Qualquer login.', 'recommended' => false],
            ],
        ]]]),
        'Este texto viria de um passo que não deve acontecer.',
    ]);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    $this->answer->refresh();
    expect($this->answer->status)->toBe(MessageStatus::Completed)
        ->and($this->answer->questions[0]->title)->toBe('Quem usa o app?')
        ->and($this->answer->steps)->toBe(1)
        ->and($this->answer->content)->not->toContain('não deve acontecer')
        ->and($this->project->versions()->count())->toBe(0);
});

function askQuestionsCall(string $id = 'call_q'): ToolCall
{
    return new ToolCall($id, 'ask_questions', ['questions' => [[
        'title' => 'Quem usa o app?',
        'type' => 'single',
        'options' => [
            ['label' => 'A equipe da loja', 'description' => 'Só funcionários.', 'recommended' => true],
            ['label' => 'Toda a empresa', 'description' => 'Qualquer login.', 'recommended' => false],
        ],
    ]]]);
}

it('keeps the SPEC.md of the planning mode as a draft, without touching the project', function (): void {
    $this->prompt->update(['plan_mode' => true]);
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/App.tsx', 'content' => 'export default () => null;']),
        new ToolCall('call_2', 'write_file', ['path' => 'SPEC.md', 'content' => "# Spec\n\n## Objetivo\nTrocas."]),
        'Gravei a spec.',
    ]);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    $this->answer->refresh();
    expect($this->project->versions()->count())->toBe(0)
        ->and($this->answer->spec_state)->toBe(SpecDraftState::Pending)
        ->and($this->answer->spec_draft)->toContain('## Objetivo')
        ->and($this->answer->plan_mode)->toBeTrue()
        ->and(app(ProjectWorkspace::class)->listFiles($this->project))->not->toContain('SPEC.md')
        ->and(app(ProjectWorkspace::class)->readFile($this->project, 'src/App.tsx'))->not->toBe('export default () => null;');
});

it('revises the pending draft: the agent sees it, and the new draft replaces it', function (): void {
    $old = Message::factory()->for($this->project)->assistant()->create([
        'plan_mode' => true, 'spec_state' => SpecDraftState::Pending, 'spec_draft' => "# Spec\n\n## Objetivo\nTrocas.",
    ]);
    $prompt = Message::factory()->for($this->project)->create(['user_id' => $this->project->owner_id, 'plan_mode' => true, 'content' => 'Inclua devoluções']);
    $answer = Message::factory()->for($this->project)->pending()->create();
    $seen = null;
    CodeAgent::fake([
        function () use (&$seen): ToolCall {
            // What the agent finds in the workspace when it starts.
            $seen = app(ProjectWorkspace::class)->readFile($this->project, 'SPEC.md');

            return new ToolCall('call_1', 'write_file', ['path' => 'SPEC.md', 'content' => "# Spec\n\n## Objetivo\nTrocas e devoluções."]);
        },
        'Revisei a spec.',
    ]);

    app(GenerateChange::class)->handle($prompt, $answer);

    expect($seen)->toBe("# Spec\n\n## Objetivo\nTrocas.")
        ->and($old->refresh()->spec_state)->toBe(SpecDraftState::Superseded)
        ->and($answer->refresh()->spec_state)->toBe(SpecDraftState::Pending)
        ->and($answer->spec_draft)->toContain('devoluções')
        ->and($this->project->versions()->count())->toBe(0);
});

it('keeps no draft when the planning answer only asks questions', function (): void {
    $this->prompt->update(['plan_mode' => true]);
    CodeAgent::fake([askQuestionsCall()]);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    expect($this->answer->refresh()->spec_state)->toBeNull();
});

it('answers without a new version when the agent changes no file', function (): void {
    CodeAgent::fake(['Use o botão de publicar no topo.']);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    expect($this->answer->refresh()->status)->toBe(MessageStatus::Completed)
        ->and($this->project->versions()->count())->toBe(0);
});

it('charges the answer in nakanos to the person who asked', function (): void {
    CodeAgent::fake([new TextResponse('Pronto.', new TextUsage(1200, 300), new Meta)]);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    expect(NakanoTransaction::query()->where('user_id', $this->prompt->user_id)->where('message_id', $this->answer->id)->value('amount'))->toBe(-2)
        ->and($this->answer->refresh()->model)->not->toBeNull();
});

it('stores the provider and every kind of token the answer spent', function (): void {
    CodeAgent::fake([new TextResponse('Pronto.', new TextUsage(1200, 300, cacheReadInputTokens: 900, cacheWriteInputTokens: 100, reasoningTokens: 40), new Meta)]);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    expect($this->answer->refresh())
        ->ai_provider_id->toBe($this->aiSettings->codeModel->ai_provider_id)
        ->input_tokens->toBe(1200)
        ->output_tokens->toBe(300)
        ->cached_input_tokens->toBe(900)
        ->cache_write_tokens->toBe(100)
        ->reasoning_tokens->toBe(40);
});

it('keeps what a failed answer did and spent before the failure', function (): void {
    CodeAgent::fake([
        new ToolCall('call_1', 'list_files', []),
        fn () => throw new RuntimeException('provider down'),
    ]);

    expect(fn () => app(GenerateChange::class)->handle($this->prompt, $this->answer))->toThrow(RuntimeException::class);

    $this->answer->refresh();
    expect($this->answer)->status->toBe(MessageStatus::Failed)
        ->ai_provider_id->toBe($this->aiSettings->codeModel->ai_provider_id)
        ->model->toBe($this->aiSettings->codeModel->name)
        ->and(collect($this->answer->activity)->pluck('type')->all())->toBe(['tool', 'step']);
});

it('marks the answer as failed and discards half-made edits when the agent fails', function (): void {
    CodeAgent::fake(function (): never {
        app(ProjectWorkspace::class)->writeFile(test()->project, 'src/half.tsx', 'broken');

        throw new RuntimeException('provider down');
    });

    expect(fn () => app(GenerateChange::class)->handle($this->prompt, $this->answer))->toThrow(RuntimeException::class);

    expect($this->answer->refresh()->status)->toBe(MessageStatus::Failed)
        ->and($this->project->versions()->count())->toBe(0)
        ->and(app(ProjectWorkspace::class)->listFiles($this->project))->not->toContain('src/half.tsx');
});

it('undoes the commit and fails the answer when recording its version fails', function (): void {
    $headBefore = app(ProjectWorkspace::class)->head($this->project);
    $this->mock(RecordVersion::class)->shouldReceive('handle')->andThrow(new RuntimeException('lock wait timeout'));
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/pages/About.tsx', 'content' => 'export default () => null;']),
        'Criei a página Sobre.',
    ]);

    expect(fn () => app(GenerateChange::class)->handle($this->prompt, $this->answer))->toThrow(RuntimeException::class, 'lock wait timeout');

    expect($this->answer->refresh()->status)->toBe(MessageStatus::Failed)
        ->and(app(ProjectWorkspace::class)->head($this->project))->toBe($headBefore)
        ->and(app(ProjectWorkspace::class)->listFiles($this->project))->not->toContain('src/pages/About.tsx');
});

it('discards edits left behind by a crashed run before starting', function (): void {
    app(ProjectWorkspace::class)->writeFile($this->project, 'src/leftover.tsx', 'junk');
    CodeAgent::fake(['Nada a mudar.']);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    expect($this->project->versions()->count())->toBe(0)
        ->and(app(ProjectWorkspace::class)->listFiles($this->project))->not->toContain('src/leftover.tsx');
});

it('tells the agent which files were edited by hand since its last answer', function (?VersionSource $later): void {
    $workspace = app(ProjectWorkspace::class);
    Message::query()->whereKey([$this->prompt->id, $this->answer->id])->delete();
    $earlierPrompt = Message::factory()->for($this->project)->create(['content' => 'Primeiro pedido']);
    $earlierAnswer = Message::factory()->for($this->project)->assistant()->create(['content' => 'Feito.']);
    $base = $workspace->head($this->project);
    Version::factory()->for($this->project)->create(['number' => 1, 'commit_sha' => $base, 'message_id' => $earlierAnswer->id]);
    $workspace->writeFile($this->project, 'src/pages/Index.tsx', 'manual');
    $manualSha = $workspace->commit($this->project, 'Manual');
    Version::factory()->for($this->project)->create(['number' => 2, 'commit_sha' => $manualSha, 'source' => VersionSource::Manual]);
    if ($later !== null) {
        $workspace->writeFile($this->project, 'SPEC.md', 'later');
        Version::factory()->for($this->project)->create(['number' => 3, 'commit_sha' => $workspace->commit($this->project, 'Later'), 'source' => $later]);
    }
    $prompt = Message::factory()->for($this->project)->create(['user_id' => $this->project->owner_id, 'content' => 'Mude o título']);
    $answer = Message::factory()->for($this->project)->pending()->create();
    CodeAgent::fake(['Ok.']);

    app(GenerateChange::class)->handle($prompt, $answer);

    CodeAgent::assertPrompted(fn ($agentPrompt): bool => str_contains($agentPrompt->prompt, 'src/pages/Index.tsx')
        && str_contains($agentPrompt->prompt, 'Mude o título'));
})->with([
    'manual edit last' => [null],
    'spec approved after it' => [VersionSource::Spec],
    'restore after it' => [VersionSource::Restore],
]);

it('records an autofix run as an autofix version and escalates the model on the second attempt', function (int $attempt, string $model): void {
    $this->aiSettings->codeModel->update(['name' => 'code-model']);
    $this->aiSettings->update(['autofix_model_id' => AiModel::factory()->create(['name' => 'smart-model'])->id]);
    $this->prompt->update(['kind' => MessageKind::Autofix, 'autofix_attempt' => $attempt]);
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/fix.ts', 'content' => 'export {};']),
        'Corrigi.',
    ]);

    app(GenerateChange::class)->handle($this->prompt->refresh(), $this->answer);

    $version = $this->project->versions()->sole();
    expect($version->source)->toBe(VersionSource::Autofix)
        ->and($version->autofix_attempt)->toBe($attempt)
        ->and($this->answer->refresh()->model)->toBe($model);
})->with([[1, 'code-model'], [2, 'smart-model']]);

it('runs on the provider and model configured in the database', function (): void {
    $settings = AiSettings::query()->sole();
    CodeAgent::fake(['Ok.']);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    CodeAgent::assertPrompted(fn ($agentPrompt): bool => $agentPrompt->provider->name() === $settings->codeModel->provider->sdkName()
        && $agentPrompt->model === $settings->codeModel->name);
});

it('fails the answer without calling the agent when no model is configured', function (): void {
    AiSettings::query()->delete();
    CodeAgent::fake(['Ok.']);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    expect($this->answer->refresh())->status->toBe(MessageStatus::Failed)
        ->error->toContain('No AI model is configured');
    CodeAgent::assertNeverPrompted();
});

it('names a version built from interview answers after the request that started the interview', function (): void {
    $answers = Message::factory()->for($this->project)->create([
        'user_id' => $this->project->owner_id,
        'kind' => MessageKind::Answers,
        'content' => "Respostas:\n- Quem usa o app? → A equipe da loja",
    ]);
    $answer = Message::factory()->for($this->project)->pending()->create();
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/pages/About.tsx', 'content' => 'export default () => null;']),
        'Pronto.',
    ]);

    app(GenerateChange::class)->handle($answers, $answer);

    expect($this->project->versions()->sole()->summary)->toBe('Crie a página Sobre');
});

it('keeps the tool calls and the text of the answer, in order, for the activity details', function (): void {
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/pages/About.tsx', 'content' => 'export default () => null;']),
        'Criei a página Sobre.',
    ]);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    $activity = collect($this->answer->refresh()->activity);
    expect($activity[0])->toMatchArray(['type' => 'tool', 'name' => 'write_file', 'ok' => true, 'arguments' => '{"path":"src/pages/About.tsx","content":"export default () => null;"}'])
        ->and($activity->where('type', 'step'))->toHaveCount(2)
        ->and($activity->where('type', 'text')->last())->toBe(['type' => 'text', 'text' => 'Criei a página Sobre.']);
});

it('keeps the activity of an answer without tool calls, for its model call', function (): void {
    CodeAgent::fake(['Só uma resposta.']);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    expect(collect($this->answer->refresh()->activity)->pluck('type')->all())->toBe(['text', 'step']);
});

it('records when the answer finished', function (): void {
    $this->travelTo(now()->startOfSecond());
    CodeAgent::fake(['Pronto.']);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    expect($this->answer->refresh()->finished_at?->toDateTimeString())->toBe(now()->toDateTimeString());
});

it('does nothing for an answer cancelled while it waited in the queue', function (): void {
    $this->answer->update(['status' => MessageStatus::Cancelled]);
    CodeAgent::fake(['Não deveria rodar.']);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    expect($this->answer->refresh()->status)->toBe(MessageStatus::Cancelled)
        ->and($this->project->versions()->count())->toBe(0);
    CodeAgent::assertNeverPrompted();
});

it('stops at the next event when cancelled, discarding the edits and keeping the text so far', function (): void {
    CodeAgent::fake([
        function (): ToolCall {
            // The person stops the answer while the agent works.
            app(CancelGeneration::class)->handle($this->answer);

            return new ToolCall('call_1', 'write_file', ['path' => 'src/pages/About.tsx', 'content' => 'export default () => null;']);
        },
        'Criei a página Sobre.',
    ]);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    expect($this->answer->refresh()->status)->toBe(MessageStatus::Cancelled)
        ->and($this->project->versions()->count())->toBe(0);
    expect(fn () => app(ProjectWorkspace::class)->readFile($this->project, 'src/pages/About.tsx'))->toThrow(InvalidWorkspacePath::class);
});

it('reads the stop flag at most once a second while the agent streams', function (): void {
    $reads = 0;
    Event::listen(CacheMissed::class, function (CacheMissed $event) use (&$reads): void {
        $reads += str_ends_with($event->key, ':cancelled') ? 1 : 0;
    });
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/a.ts', 'content' => 'export const a = 1;']),
        new ToolCall('call_2', 'write_file', ['path' => 'src/b.ts', 'content' => 'export const b = 1;']),
        new ToolCall('call_3', 'write_file', ['path' => 'src/c.ts', 'content' => 'export const c = 1;']),
        'Criei os arquivos.',
    ]);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    // Once at the first event, once when the stream ends (a slow machine may cross a second).
    expect($reads)->toBeLessThanOrEqual(3);
});

it('leaves a cancelled answer and the request it answered out of the agent history', function (): void {
    Message::factory()->for($this->project)->create(['user_id' => $this->project->owner_id, 'content' => 'Pedido cancelado']);
    Message::factory()->for($this->project)->assistant()->create(['status' => MessageStatus::Cancelled, 'content' => 'Comecei...']);
    $prompt = Message::factory()->for($this->project)->create(['user_id' => $this->project->owner_id, 'content' => 'Crie a página Contato']);
    $answer = Message::factory()->for($this->project)->pending()->create();
    CodeAgent::fake(['Pronto.']);

    app(GenerateChange::class)->handle($prompt, $answer);

    CodeAgent::assertPrompted(fn ($prompt) => ! collect($prompt->agent->messages())->contains(fn ($message) => str_contains((string) $message->content, 'Pedido cancelado')));
});

it('undoes the commit and keeps the answer cancelled when the stop lands while committing', function (): void {
    $headBefore = app(ProjectWorkspace::class)->head($this->project);
    CodeAgent::fake([
        new ToolCall('call_1', 'write_file', ['path' => 'src/pages/About.tsx', 'content' => 'export default () => null;']),
        function (): string {
            // Cancelled in the database after the run's last check of the stop request.
            Message::query()->whereKey($this->answer->id)->update(['status' => MessageStatus::Cancelled->value]);

            return 'Criei a página Sobre.';
        },
    ]);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    expect($this->answer->refresh()->status)->toBe(MessageStatus::Cancelled)
        ->and($this->project->versions()->count())->toBe(0)
        ->and(app(ProjectWorkspace::class)->head($this->project))->toBe($headBefore);
});

it('puts the body of the skills tagged on the request in the prompt, under the agent rules, and offers to load their references', function (): void {
    $skill = AgentSkill::factory()->create(['name' => 'laws-of-ux', 'title' => 'Laws of UX', 'body' => "# Laws of UX\nUse Fitts."]);
    AgentSkillReference::factory()->for($skill, 'skill')->create(['path' => 'references/perception.md', 'content' => 'Proximity']);
    $this->prompt->update(['skills' => [$skill->id]]);
    CodeAgent::fake(['Pronto.']);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    CodeAgent::assertPrompted(fn ($agentPrompt): bool => str_contains($agentPrompt->prompt, "# Laws of UX\nUse Fitts.")
        && str_contains($agentPrompt->prompt, 'references/perception.md')
        && str_ends_with($agentPrompt->prompt, (string) $this->prompt->content)
        && collect($agentPrompt->agent->tools())->contains(fn ($tool): bool => $tool instanceof LoadSkill));
});

it('leaves out a tagged skill turned off in the catalog since the request was sent, and records only what the agent got', function (): void {
    $off = AgentSkill::factory()->inactive()->create(['body' => 'Corpo desligado']);
    $on = AgentSkill::factory()->create();
    $this->prompt->update(['skills' => [$off->id, $on->id]]);
    CodeAgent::fake(['Pronto.']);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    CodeAgent::assertPrompted(fn ($agentPrompt): bool => ! str_contains($agentPrompt->prompt, 'Corpo desligado'));
    expect($this->answer->skillsUsed()->pluck('agent_skills.id')->all())->toBe([$on->id]);
});

it('tells the agent which files the request attached and shows it the images', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('project-files/1/tela.png', 'png');
    $image = ProjectFile::factory()->for($this->project)->image()->create(['name' => 'tela.png', 'path' => 'project-files/1/tela.png']);
    $sheet = ProjectFile::factory()->for($this->project)->create(['name' => 'Metas.xlsx', 'extension' => 'xlsx', 'content' => '## Aba: Lojas']);
    $this->prompt->update(['attachments' => [$image->id, $sheet->id]]);
    CodeAgent::fake(['Pronto.']);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    CodeAgent::assertPrompted(fn ($agentPrompt): bool => str_contains($agentPrompt->prompt, 'tela.png, Metas.xlsx')
        && $agentPrompt->attachments->count() === 1);
});

it('shows the agent a scanned PDF attached to the request as a document', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('project-files/1/scan.pdf', '%PDF');
    $scan = ProjectFile::factory()->for($this->project)->create(['name' => 'scan.pdf', 'extension' => 'pdf', 'path' => 'project-files/1/scan.pdf', 'content' => null]);
    $this->prompt->update(['attachments' => [$scan->id]]);
    CodeAgent::fake(['Pronto.']);

    app(GenerateChange::class)->handle($this->prompt, $this->answer);

    CodeAgent::assertPrompted(fn ($agentPrompt): bool => $agentPrompt->attachments->count() === 1);
});
