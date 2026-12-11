<?php

declare(strict_types=1);

use App\Actions\Assessments\RunAssessmentTurn;
use App\Ai\Agents\AssessmentAgent;
use App\Ai\Tools\AskQuestion;
use App\Ai\Tools\FinishAssessment;
use App\Ai\Tools\SearchYoutube;
use App\Data\Youtube\RecommendedVideoData;
use App\Data\Youtube\YoutubeVideoData;
use App\Enums\AiLevel;
use App\Enums\MessageStatus;
use App\Events\AssessmentUpdated;
use App\Exceptions\Ai\AiNotConfigured;
use App\Models\AiAssessment;
use App\Models\AiAssessmentMessage;
use App\Models\AiSettings;
use App\Models\NakanoTransaction;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\ToolCall;

usesConfiguredAi();

beforeEach(function (): void {
    Event::fake([AssessmentUpdated::class]);
});

function assessmentTurn(int $earlierUserMessages = 0): AiAssessmentMessage
{
    $assessment = AiAssessment::factory()->create();
    AiAssessmentMessage::factory()->for($assessment, 'assessment')->count($earlierUserMessages)->create();
    AiAssessmentMessage::factory()->for($assessment, 'assessment')->create(['content' => 'Uso IA para resumir textos.']);

    return AiAssessmentMessage::factory()->for($assessment, 'assessment')->pending()->create();
}

function finishCall(array $arguments = []): ToolCall
{
    return new ToolCall('call_1', FinishAssessment::NAME, [
        'level' => 'intermediate',
        'reason' => 'Já usa IA no trabalho, mas sem técnica.',
        'interest' => 'Apresentações',
        'videos' => [],
        ...$arguments,
    ]);
}

it('stores the answer and tells the person', function (): void {
    AssessmentAgent::fake(['Legal! Para que você usa IA no trabalho?']);
    $answer = assessmentTurn();

    app(RunAssessmentTurn::class)->handle($answer);

    expect($answer->refresh())
        ->status->toBe(MessageStatus::Completed)
        ->content->toBe('Legal! Para que você usa IA no trabalho?')
        ->and($answer->assessment->isFinished())->toBeFalse();
    Event::assertDispatched(AssessmentUpdated::class, fn (AssessmentUpdated $event): bool => $event->userId === $answer->assessment->user_id
        && $event->update->status === MessageStatus::Completed);
});

it('does not charge nakanos', function (): void {
    AssessmentAgent::fake(['Oi!']);
    $answer = assessmentTurn();
    $before = $answer->assessment->user->nakanos;

    app(RunAssessmentTurn::class)->handle($answer);

    expect($answer->assessment->user->refresh()->nakanos)->toBe($before)
        ->and(NakanoTransaction::query()->count())->toBe(0);
});

it('records the level when the agent finishes the assessment', function (): void {
    AssessmentAgent::fake([finishCall()]);
    $answer = assessmentTurn();

    app(RunAssessmentTurn::class)->handle($answer);

    expect($answer->assessment->refresh())
        ->level->toBe(AiLevel::Intermediate)
        ->interest->toBe('Apresentações')
        ->reason->toBe('Já usa IA no trabalho, mas sem técnica.')
        ->isFinished()->toBeTrue()
        ->and($answer->refresh()->status)->toBe(MessageStatus::Completed);
});

it('keeps the assessment open when the agent sends an unknown level', function (): void {
    AssessmentAgent::fake([finishCall(['level' => 'expert']), 'Vamos continuar.']);
    $answer = assessmentTurn();

    app(RunAssessmentTurn::class)->handle($answer);

    expect($answer->assessment->refresh()->isFinished())->toBeFalse();
});

it('closes the assessment after the last allowed message even when the agent did not finish it', function (): void {
    AssessmentAgent::fake(['Mais uma pergunta?']);
    $answer = assessmentTurn(earlierUserMessages: AiAssessment::MAX_USER_MESSAGES - 1);

    app(RunAssessmentTurn::class)->handle($answer);

    expect($answer->assessment->refresh())
        ->isFinished()->toBeTrue()
        ->level->toBeNull();
});

it('fails the answer when no model can run the assessment', function (): void {
    AiSettings::query()->update(['code_model_id' => null]);
    $answer = assessmentTurn();

    expect(fn () => app(RunAssessmentTurn::class)->handle($answer))->toThrow(AiNotConfigured::class)
        ->and($answer->refresh()->status)->toBe(MessageStatus::Failed);
});

it('does not run an answer that is no longer pending', function (): void {
    AssessmentAgent::fake()->preventStrayPrompts();
    $answer = assessmentTurn();
    $answer->update(['status' => MessageStatus::Failed]);

    app(RunAssessmentTurn::class)->handle($answer);

    expect($answer->refresh()->status)->toBe(MessageStatus::Failed);
});

function youtubeFinds(string ...$ids): void
{
    Http::fake(['www.googleapis.com/*' => Http::response(['items' => array_map(fn (string $id): array => [
        'id' => ['videoId' => $id],
        'snippet' => ['title' => "Vídeo {$id}", 'channelTitle' => 'Canal', 'thumbnails' => ['medium' => ['url' => "https://i.ytimg.com/vi/{$id}/mqdefault.jpg"]]],
    ], $ids)])]);
}

it('builds the trail from videos the search found, with a theme and a tip for each', function (): void {
    youtubeFinds('v1', 'v2');
    AssessmentAgent::fake([
        new ToolCall('call_0', SearchYoutube::NAME, ['query' => 'prompts para iniciantes']),
        finishCall(['videos' => [
            ['id' => 'v1', 'theme' => 'Fundamentos de IA', 'tip' => 'Crie um projeto.'],
            ['id' => 'v2', 'theme' => 'Prompting', 'tip' => 'Peça um app de cadastro.'],
        ]]),
    ]);
    $answer = assessmentTurn();

    app(RunAssessmentTurn::class)->handle($answer);

    expect($answer->assessment->refresh()->videos[1])->toEqual(new RecommendedVideoData(
        new YoutubeVideoData('v2', 'Vídeo v2', 'Canal', 'https://i.ytimg.com/vi/v2/mqdefault.jpg'),
        'Prompting',
        'Peça um app de cadastro.',
    ));
});

it('keeps one theme name whatever case the model wrote it in', function (): void {
    youtubeFinds('v1', 'v2');
    AssessmentAgent::fake([
        new ToolCall('call_0', SearchYoutube::NAME, ['query' => 'prompts']),
        finishCall(['videos' => [['id' => 'v1', 'theme' => 'Prompting', 'tip' => 'a'], ['id' => 'v2', 'theme' => 'prompting ', 'tip' => 'b']]]),
    ]);
    $answer = assessmentTurn();

    app(RunAssessmentTurn::class)->handle($answer);

    expect(array_keys($answer->assessment->refresh()->trail()))->toBe(['Prompting']);
});

it('refuses a trail shorter than the searches allow and keeps the assessment open', function (): void {
    youtubeFinds(...array_map(fn (int $n): string => "v{$n}", range(1, 12)));
    AssessmentAgent::fake([
        new ToolCall('call_0', SearchYoutube::NAME, ['query' => 'ia']),
        finishCall(['videos' => [['id' => 'v1', 'theme' => 'Prompting', 'tip' => 'a'], ['id' => 'v2', 'theme' => 'Prompting', 'tip' => 'b']]]),
        'Vou completar a trilha.',
    ]);
    $answer = assessmentTurn();

    app(RunAssessmentTurn::class)->handle($answer);

    expect($answer->assessment->refresh()->isFinished())->toBeFalse();
});

it('refuses a video id no search returned and keeps the assessment open', function (): void {
    AssessmentAgent::fake([finishCall(['videos' => [['id' => 'invented', 'theme' => 'Prompting', 'tip' => 'x']]]), 'Vou buscar de novo.']);
    $answer = assessmentTurn();

    app(RunAssessmentTurn::class)->handle($answer);

    expect($answer->assessment->refresh()->isFinished())->toBeFalse();
});

it('finishes without videos when the search fails', function (): void {
    Http::fake(['www.googleapis.com/*' => Http::response(['error' => ['message' => 'quotaExceeded']], 403)]);
    AssessmentAgent::fake([
        new ToolCall('call_0', SearchYoutube::NAME, ['query' => 'ia']),
        finishCall(['videos' => []]),
    ]);
    $answer = assessmentTurn();

    app(RunAssessmentTurn::class)->handle($answer);

    expect($answer->assessment->refresh())
        ->isFinished()->toBeTrue()
        ->videos->toBe([]);
});

it('stops searching after the limit of an answer', function (): void {
    youtubeFinds('v1');
    AssessmentAgent::fake([
        ...array_map(fn (int $n): ToolCall => new ToolCall("call_s{$n}", SearchYoutube::NAME, ['query' => "busca {$n}"]), range(1, SearchYoutube::MAX_SEARCHES + 1)),
        'Pronto.',
    ]);

    app(RunAssessmentTurn::class)->handle(assessmentTurn());

    Http::assertSentCount(SearchYoutube::MAX_SEARCHES);
});

it('recommends a video given twice only once', function (): void {
    youtubeFinds('v1');
    AssessmentAgent::fake([
        new ToolCall('call_0', SearchYoutube::NAME, ['query' => 'ia']),
        finishCall(['videos' => [['id' => 'v1', 'theme' => 'Prompting', 'tip' => 'a'], ['id' => 'v1', 'theme' => 'Prompting', 'tip' => 'b']]]),
    ]);
    $answer = assessmentTurn();

    app(RunAssessmentTurn::class)->handle($answer);

    expect($answer->assessment->refresh()->videos)->toHaveCount(1);
});

it('opens the interview with a question before the person said anything', function (): void {
    AssessmentAgent::fake([
        new ToolCall('call_q', AskQuestion::NAME, ['question' => 'Com que frequência você usa IA?', 'options' => ['Nunca', 'Às vezes', 'Todo dia']]),
    ]);
    $assessment = AiAssessment::factory()->create();
    $turn = AiAssessmentMessage::factory()->for($assessment, 'assessment')->pending()->create();

    app(RunAssessmentTurn::class)->handle($turn);

    expect($turn->refresh())
        ->status->toBe(MessageStatus::Completed)
        ->content->toBe('Com que frequência você usa IA?')
        ->options->toBe(['Nunca', 'Às vezes', 'Todo dia']);
    AssessmentAgent::assertPrompted('Start the interview.');
});

it('refuses a question with too few options and keeps no options', function (): void {
    AssessmentAgent::fake([
        new ToolCall('call_q', AskQuestion::NAME, ['question' => 'Usa IA?', 'options' => ['Sim', 'Sim']]),
        'Me conte mais.',
    ]);
    $turn = assessmentTurn();

    app(RunAssessmentTurn::class)->handle($turn);

    expect($turn->refresh()->options)->toBeNull();
});

it('starts the history with the person, before the agent\'s first question', function (): void {
    AssessmentAgent::fake(['Legal.']);
    $assessment = AiAssessment::factory()->create();
    AiAssessmentMessage::factory()->for($assessment, 'assessment')->question()->create();
    AiAssessmentMessage::factory()->for($assessment, 'assessment')->create(['content' => 'Às vezes']);
    $turn = AiAssessmentMessage::factory()->for($assessment, 'assessment')->pending()->create();

    app(RunAssessmentTurn::class)->handle($turn);

    AssessmentAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Às vezes'
        && array_map(fn (Message $message): string => $message::class, iterator_to_array($prompt->agent->messages())) === [UserMessage::class, AssistantMessage::class]);
});
