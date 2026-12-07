<?php

declare(strict_types=1);

use App\Ai\Agents\ModelCheckAgent;
use App\Ai\Tools\ReportCheck;
use App\Enums\AiDriver;
use App\Livewire\Admin\Models;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiSettings;
use App\Models\User;
use Laravel\Ai\Responses\Data\ToolCall;
use Livewire\Livewire;

it('creates and edits a provider without showing the key back', function (): void {
    $component = Livewire::actingAs(User::factory()->admin()->create())->test(Models::class)
        ->call('createProvider')
        ->set('providerForm.name', 'Anthropic')
        ->set('providerForm.driver', AiDriver::Anthropic->value)
        ->set('providerForm.api_key', 'sk-ant-secret-wxyz')
        ->call('saveProvider')
        ->assertHasNoErrors()
        ->assertSee('Anthropic')
        ->assertSee('…wxyz')
        ->assertDontSee('sk-ant-secret');

    $provider = AiProvider::query()->sole();

    $component->call('editProvider', $provider->id)
        ->assertSet('providerForm.api_key', '')
        ->set('providerForm.name', 'Claude')
        ->call('saveProvider')
        ->assertHasNoErrors();

    expect($provider->refresh())->name->toBe('Claude')->api_key->toBe('sk-ant-secret-wxyz');
});

it('asks for what each driver needs', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Models::class)
        ->call('createProvider')
        ->set('providerForm.name', 'Azure')
        ->set('providerForm.driver', AiDriver::Azure->value)
        ->set('providerForm.api_key', 'k')
        ->call('saveProvider')
        ->assertHasErrors(['providerForm.url', 'providerForm.api_version'])
        ->set('providerForm.driver', AiDriver::OpenAiCompatible->value)
        ->set('providerForm.api_key', '')
        ->set('providerForm.url', 'http://ollama:11434/v1')
        ->call('saveProvider')
        ->assertHasNoErrors();
});

it('creates a model with prices typed with a comma', function (): void {
    $provider = AiProvider::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Models::class)
        ->call('createModel')
        ->assertSet('modelForm.ai_provider_id', $provider->id)
        ->set('modelForm.name', 'gpt-6.1-sol')
        ->set('modelForm.input_price', '1,25')
        ->set('modelForm.output_price', '10')
        ->call('saveModel')
        ->assertHasNoErrors();

    expect(AiModel::query()->sole())->input_price->toBe('1.2500')->output_price->toBe('10.0000')->cache_read_price->toBeNull();
});

it('rejects a model name the provider already has', function (): void {
    $model = AiModel::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Models::class)
        ->call('createModel')
        ->set('modelForm.ai_provider_id', $model->ai_provider_id)
        ->set('modelForm.name', $model->name)
        ->call('saveModel')
        ->assertHasErrors(['modelForm.name']);
});

it('puts a model in use only when it passes the check', function (): void {
    $settings = AiSettings::factory()->create();
    $candidate = AiModel::factory()->create();
    $component = Livewire::actingAs(User::factory()->admin()->create())->test(Models::class);

    ModelCheckAgent::fake(['OK']);
    $component->set('usage.code', $candidate->id)
        ->call('assign', 'code')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => str_starts_with($params['slots']['text'], 'O modelo não passou no teste'))
        ->assertSet('usage.code', $settings->code_model_id);

    ModelCheckAgent::fake([new ToolCall('call_1', ReportCheck::NAME, ['status' => 'ok']), 'OK']);
    $component->set('usage.code', $candidate->id)
        ->call('assign', 'code')
        ->assertHasNoErrors();

    expect($settings->refresh()->code_model_id)->toBe($candidate->id);
});

it('requires a code model', function (): void {
    AiSettings::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Models::class)
        ->set('usage.code', null)
        ->call('assign', 'code')
        ->assertHasErrors(['usage.code']);
});

it('lets the autofix role fall back to the code model again', function (): void {
    $settings = AiSettings::factory()->create(['autofix_model_id' => AiModel::factory()]);

    Livewire::actingAs(User::factory()->admin()->create())->test(Models::class)
        ->set('usage.autofix', '')
        ->call('assign', 'autofix')
        ->assertHasNoErrors();

    expect($settings->refresh()->autofix_model_id)->toBeNull();
});

it('keeps an in-use model unchanged when its new name fails the check', function (): void {
    $settings = AiSettings::factory()->create();
    ModelCheckAgent::fake(['OK']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Models::class)
        ->call('editModel', $settings->code_model_id)
        ->set('modelForm.name', 'nome-errado')
        ->call('saveModel')
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => str_starts_with($params['slots']['text'], 'Um modelo em uso não passou no teste'));

    expect($settings->codeModel->refresh()->name)->not->toBe('nome-errado');
});

it('tells why a model in use cannot be deleted', function (): void {
    $settings = AiSettings::factory()->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Models::class)
        ->call('deleteModel', $settings->code_model_id)
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => str_starts_with($params['slots']['text'], 'Este modelo está em uso'))
        ->call('deleteProvider', $settings->codeModel->ai_provider_id)
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => str_starts_with($params['slots']['text'], 'Um modelo deste provedor está em uso'));

    expect(AiModel::query()->whereKey($settings->code_model_id)->exists())->toBeTrue();
});

it('tests a model', function (): void {
    $model = AiModel::factory()->create();
    ModelCheckAgent::fake([new ToolCall('call_1', ReportCheck::NAME, ['status' => 'ok']), 'OK']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Models::class)
        ->call('testModel', $model->id)
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => str_starts_with($params['slots']['text'], 'Modelo funcionando'));
});

it('warns when the code agent has no model', function (): void {
    Livewire::actingAs(User::factory()->admin()->create())->test(Models::class)
        ->assertSee('Nenhum modelo em uso pelo agente de código.');
});

it('is only reachable by admins', function (): void {
    $this->actingAs(User::factory()->create())->get(route('admin.models'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.models'))->assertOk();
});
