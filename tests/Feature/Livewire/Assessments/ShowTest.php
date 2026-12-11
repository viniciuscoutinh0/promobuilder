<?php

declare(strict_types=1);

use App\Data\Youtube\RecommendedVideoData;
use App\Data\Youtube\YoutubeVideoData;
use App\Enums\AiLevel;
use App\Enums\MessageStatus;
use App\Jobs\RunAssessmentTurnJob;
use App\Livewire\Assessments\Show;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

usesConfiguredAi();

it('sends guests to the login', function (): void {
    $this->get(route('assessments.show'))->assertRedirect(route('login'));
});

it('is hidden without the YouTube key', function (): void {
    config()->set('services.youtube.key', null);

    $this->actingAs(User::factory()->create())->get(route('assessments.show'))->assertNotFound();
});

it('opens the page', function (): void {
    $this->actingAs(User::factory()->create())->get(route('assessments.show'))->assertOk()->assertSee('Vamos começar?');
});

it('sends a message and streams its answer', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $user = User::factory()->create();

    Livewire::actingAs($user)->test(Show::class)
        ->set('prompt', 'Nunca usei IA.')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('prompt', '')
        ->assertSee('Nunca usei IA.')
        ->assertSee('Digitando…');

    Queue::assertPushed(RunAssessmentTurnJob::class);
});

it('requires a message', function (): void {
    Livewire::actingAs(User::factory()->create())->test(Show::class)
        ->set('prompt', '')
        ->call('send')
        ->assertHasErrors(['prompt' => 'required']);
});

it('refuses a message while the last one is answered', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $assessment = AiAssessment::factory()->create();
    AiAssessmentMessage::factory()->for($assessment, 'assessment')->pending()->create();

    Livewire::actingAs($assessment->user)->test(Show::class)
        ->set('prompt', 'Oi')
        ->call('send')
        ->assertDispatched('toast-show')
        ->assertSet('prompt', 'Oi');
});

it('shows only the person\'s own assessment', function (): void {
    $other = AiAssessment::factory()->create();
    AiAssessmentMessage::factory()->for($other, 'assessment')->create(['content' => 'Segredo de outra pessoa']);

    Livewire::actingAs(User::factory()->create())->test(Show::class)
        ->assertDontSee('Segredo de outra pessoa');
});

it('shows the result and hides the composer once finished, and restarts', function (): void {
    $assessment = AiAssessment::factory()->finished(AiLevel::Advanced)->create();

    Livewire::actingAs($assessment->user)->test(Show::class)
        ->assertSee('Avançado')
        ->assertDontSee('Escreva sua resposta…')
        ->call('restart')
        ->assertSee('Escreva sua resposta…');

    expect(AiAssessment::query()->where('user_id', $assessment->user_id)->count())->toBe(2);
});

it('reloads the conversation when an answer ends', function (): void {
    $assessment = AiAssessment::factory()->create();
    $answer = AiAssessmentMessage::factory()->for($assessment, 'assessment')->pending()->create();
    $component = Livewire::actingAs($assessment->user)->test(Show::class)->assertSee('Digitando…');
    $answer->update(['status' => MessageStatus::Completed, 'content' => 'Para que você usa IA?']);

    $component->call('onAssessmentUpdated', ['message_id' => $answer->id, 'status' => MessageStatus::Completed->value, 'content' => 'Para que você usa IA?'])
        ->assertSet('liveMessageId', null)
        ->assertSee('Para que você usa IA?');
});

it('links the recommended videos with their tip', function (): void {
    $assessment = AiAssessment::factory()->finished()->create(['videos' => [
        new RecommendedVideoData(new YoutubeVideoData('abc123', 'Prompts na prática', 'Canal IA', null), 'Peça um formulário.'),
    ]]);

    Livewire::actingAs($assessment->user)->test(Show::class)
        ->assertSee('https://www.youtube.com/watch?v=abc123')
        ->assertSee('Prompts na prática')
        ->assertSee('Peça um formulário.');
});

it('warns when a finished assessment has no videos', function (): void {
    $assessment = AiAssessment::factory()->finished()->create();

    Livewire::actingAs($assessment->user)->test(Show::class)->assertSee('Desta vez não houve vídeos para recomendar.');
});
