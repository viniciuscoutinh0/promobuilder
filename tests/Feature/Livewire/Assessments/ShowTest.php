<?php

declare(strict_types=1);

use App\Actions\Assessments\CompleteAssessment;
use App\Data\Youtube\RecommendedVideoData;
use App\Data\Youtube\YoutubeVideoData;
use App\Enums\AiLevel;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\RunAssessmentTurnJob;
use App\Livewire\Assessments\Show;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

usesConfiguredAi();

function openQuestion(): AiAssessmentMessage
{
    return AiAssessmentMessage::factory()->for(AiAssessment::factory(), 'assessment')
        ->question('Com que frequência você usa IA?', ['Nunca', 'Às vezes', 'Todo dia'])
        ->create();
}

it('reads nothing until the person opens the flyout', function (): void {
    openQuestion();

    Livewire::actingAs(AiAssessment::query()->sole()->user)->test(Show::class)
        ->assertDontSee('Com que frequência você usa IA?');
});

it('does not open without the YouTube key', function (): void {
    config()->set('services.youtube.key', null);

    Livewire::actingAs(User::factory()->create())->test(Show::class)->call('openFlyout')->assertNotFound();
});

it('starts the interview from the button, without starting it on opening the flyout', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $user = User::factory()->create();

    $component = Livewire::actingAs($user)->test(Show::class)
        ->call('openFlyout')
        ->assertSee('Começar a avaliação');
    expect(AiAssessment::query()->count())->toBe(0);

    $component->call('start')->assertSee(['Preparando a pergunta…', 'Pergunta 1 de até 10']);

    Queue::assertPushed(RunAssessmentTurnJob::class);
});

it('shows the question with its options and answers with the one clicked', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $question = openQuestion();

    Livewire::actingAs($question->assessment->user)->test(Show::class)->call('openFlyout')
        ->assertSee(['Com que frequência você usa IA?', 'Nunca', 'Às vezes', 'Todo dia'])
        ->call('choose', 1)
        ->assertSee('Preparando a pergunta…')
        ->assertDontSeeHtml('wire:click="choose(');

    expect($question->assessment->messages()->where('role', MessageRole::User->value)->sole()->content)->toBe('Às vezes');
    Queue::assertPushed(RunAssessmentTurnJob::class);
});

it('ignores an option the question does not have', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $question = openQuestion();

    Livewire::actingAs($question->assessment->user)->test(Show::class)->call('openFlyout')->call('choose', 9);

    Queue::assertNothingPushed();
});

it('answers in the person\'s own words', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $question = openQuestion();

    Livewire::actingAs($question->assessment->user)->test(Show::class)->call('openFlyout')
        ->set('prompt', 'Uso só no celular.')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('prompt', '');

    expect($question->assessment->messages()->where('role', MessageRole::User->value)->sole()->content)->toBe('Uso só no celular.');
});

it('requires an answer in the person\'s own words', function (): void {
    $question = openQuestion();

    Livewire::actingAs($question->assessment->user)->test(Show::class)->call('openFlyout')
        ->set('prompt', '')
        ->call('send')
        ->assertHasErrors(['prompt' => 'required']);
});

it('tells the person when the answer is refused and keeps it', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $question = openQuestion();
    $question->assessment->update(['finished_at' => now()]);

    Livewire::actingAs($question->assessment->user)->test(Show::class)->call('openFlyout')
        ->set('prompt', 'Oi')
        ->call('send')
        ->assertDispatched('toast-show')
        ->assertSet('prompt', 'Oi');

    Queue::assertNothingPushed();
});

it('offers to run a failed turn again', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $failed = AiAssessmentMessage::factory()->for(AiAssessment::factory(), 'assessment')->pending()->create(['status' => MessageStatus::Failed]);

    Livewire::actingAs($failed->assessment->user)->test(Show::class)->call('openFlyout')
        ->assertSee('Tentar de novo')
        ->call('retry')
        ->assertSee('Preparando a pergunta…');

    Queue::assertPushed(RunAssessmentTurnJob::class);
});

it('shows only the person\'s own assessment', function (): void {
    openQuestion();

    Livewire::actingAs(User::factory()->create())->test(Show::class)->call('openFlyout')
        ->assertDontSee('Com que frequência você usa IA?')
        ->call('choose', 0);

    expect(AiAssessmentMessage::query()->where('role', MessageRole::User->value)->count())->toBe(0);
});

it('shows the result once and for good, without starting again', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $assessment = AiAssessment::factory()->withTrail(AiLevel::Advanced)->create();

    Livewire::actingAs($assessment->user)->test(Show::class)->call('openFlyout')
        ->assertSee('Avançado')
        ->assertDontSee(['Ou responda com suas palavras…', 'Fazer de novo'])
        ->call('start')
        ->assertDispatched('toast-show');

    expect(AiAssessment::query()->where('user_id', $assessment->user_id)->count())->toBe(1);
    Queue::assertNothingPushed();
});

it('shows the trail grouped by theme, in the order to watch, with a link and a tip per video', function (): void {
    $video = fn (string $id, string $theme, string $tip): RecommendedVideoData => new RecommendedVideoData(new YoutubeVideoData($id, "Aula {$id}", 'Canal IA', null), $theme, $tip);
    $assessment = AiAssessment::factory()->finished()->create(['videos' => [
        $video('a1', 'Fundamentos de IA', 'Crie um projeto.'),
        $video('p1', 'Prompting', 'Peça um formulário.'),
        $video('a2', 'Fundamentos de IA', 'Use o Modo Planejar.'),
    ]]);

    Livewire::actingAs($assessment->user)->test(Show::class)->call('openFlyout')
        ->assertSee(['Sua trilha', '3 vídeos em 2 temas', 'https://www.youtube.com/watch?v=p1', 'Peça um formulário.'])
        ->assertSeeInOrder(['Fundamentos de IA', 'Aula a1', 'Aula a2', 'Prompting', 'Aula p1']);
});

it('offers to do it again when the search failed and the trail is empty', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $assessment = AiAssessment::factory()->finished()->create();

    Livewire::actingAs($assessment->user)->test(Show::class)->call('openFlyout')
        ->assertSee(['Desta vez a busca de vídeos não funcionou', 'Fazer de novo para receber a trilha'])
        ->call('start')
        ->assertSee('Preparando a pergunta…');

    Queue::assertPushed(RunAssessmentTurnJob::class);
});

it('shows the next question when the agent\'s turn ends', function (): void {
    $turn = AiAssessmentMessage::factory()->for(AiAssessment::factory(), 'assessment')->pending()->create();
    $component = Livewire::actingAs($turn->assessment->user)->test(Show::class)->call('openFlyout')->assertSee('Preparando a pergunta…');
    $turn->update(['status' => MessageStatus::Completed, 'content' => 'Para que você usa IA?', 'options' => ['Textos', 'Planilhas', 'Código']]);

    $component->call('onAssessmentUpdated', ['message_id' => $turn->id, 'status' => MessageStatus::Completed->value, 'content' => 'Para que você usa IA?'])
        ->assertSet('liveMessageId', null)
        ->assertSee(['Para que você usa IA?', 'Planilhas']);
});

it('lets the person answer an agent turn that came without options', function (): void {
    Queue::fake([RunAssessmentTurnJob::class]);
    $turn = AiAssessmentMessage::factory()->for(AiAssessment::factory(), 'assessment')->question('Me conte mais.', [])->create(['options' => null]);

    Livewire::actingAs($turn->assessment->user)->test(Show::class)->call('openFlyout')
        ->assertSee('Sua resposta…')
        ->assertDontSee('Opções de resposta')
        ->set('prompt', 'Uso para e-mails.')
        ->call('send');

    Queue::assertPushed(RunAssessmentTurnJob::class);
});

it('celebrates the first conclusion with confetti and the new balance', function (): void {
    $turn = AiAssessmentMessage::factory()->for(AiAssessment::factory(), 'assessment')->pending()->create();
    $component = Livewire::actingAs($turn->assessment->user)->test(Show::class)->call('openFlyout');
    app(CompleteAssessment::class)->handle($turn->assessment, AiLevel::Beginner, 'Começando.', 'Apps', []);
    $turn->update(['status' => MessageStatus::Completed, 'content' => 'Pronto!']);

    $component->call('onAssessmentUpdated', ['message_id' => $turn->id, 'status' => MessageStatus::Completed->value, 'content' => 'Pronto!'])
        ->assertDispatched('ai-assessment-rewarded')
        ->assertDispatched('nakanos-changed')
        ->assertSee('+2.000 nakanos');
});

it('does not celebrate a result the person already saw', function (): void {
    $assessment = AiAssessment::factory()->finished()->create();
    $last = AiAssessmentMessage::factory()->for($assessment, 'assessment')->question()->create();

    Livewire::actingAs($assessment->user)->test(Show::class)->call('openFlyout')
        ->call('onAssessmentUpdated', ['message_id' => $last->id, 'status' => MessageStatus::Completed->value, 'content' => ''])
        ->assertNotDispatched('ai-assessment-rewarded');
});
