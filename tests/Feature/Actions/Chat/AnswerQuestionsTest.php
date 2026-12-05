<?php

declare(strict_types=1);

use App\Actions\Chat\AnswerQuestions;
use App\Data\Chat\AnswerData;
use App\Data\Chat\ChatRequestData;
use App\Enums\MessageKind;
use App\Exceptions\Chat\InvalidAnswers;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;
use App\Models\Project;
use App\Queries\Chat\OpenQuestionRoundQuery;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $this->project = Project::factory()->create();
    $this->round = Message::factory()->for($this->project)->questionRound()->create();
});

it('sends the answers as a request the agent reads as text', function (): void {
    $answers = ['q1' => ['options' => ['q1o2'], 'other' => null], 'q2' => ['options' => ['q2o1', 'q2o2'], 'other' => 'Exportar CSV']];

    app(AnswerQuestions::class)->handle($this->round, $this->project->owner, $answers);

    $request = $this->project->messages()->where('role', 'user')->sole();
    expect($request->kind)->toBe(MessageKind::Answers)
        ->and(array_map(fn (AnswerData $answer): array => $answer->toArray(), $request->answers))->toBe($answers)
        ->and($request->content)->toBe("Respostas:\n- Quem usa o app? → Toda a empresa\n- Quais telas? → Cadastro; Relatório; Outro: Exportar CSV")
        ->and(app(OpenQuestionRoundQuery::class)->handle($this->project))->toBeNull();
    Queue::assertPushed(GenerateChangeJob::class);
});

it('accepts a free text answer in place of the options', function (): void {
    app(AnswerQuestions::class)->handle($this->round, $this->project->owner, [
        'q1' => ['options' => [], 'other' => 'Só os gerentes'],
        'q2' => ['options' => ['q2o1'], 'other' => null],
    ]);

    expect($this->project->messages()->where('role', 'user')->sole()->content)->toContain('Quem usa o app? → Outro: Só os gerentes');
});

it('refuses answers the questionnaire would not send', function (array $answers): void {
    expect(fn () => app(AnswerQuestions::class)->handle($this->round, $this->project->owner, $answers))
        ->toThrow(InvalidAnswers::class);

    expect($this->project->messages()->where('role', 'user')->count())->toBe(0);
})->with([
    'a question without answer' => [['q1' => ['options' => ['q1o1'], 'other' => null]]],
    'an empty answer' => [['q1' => ['options' => [], 'other' => ' '], 'q2' => ['options' => ['q2o1'], 'other' => null]]],
    'an option of another question' => [['q1' => ['options' => ['q2o1'], 'other' => null], 'q2' => ['options' => ['q2o1'], 'other' => null]]],
    'two answers to a single choice' => [['q1' => ['options' => ['q1o1', 'q1o2'], 'other' => null], 'q2' => ['options' => ['q2o1'], 'other' => null]]],
    'an option and free text in a single choice' => [['q1' => ['options' => ['q1o1'], 'other' => 'x'], 'q2' => ['options' => ['q2o1'], 'other' => null]]],
    'free text longer than a typed request' => [['q1' => ['options' => [], 'other' => str_repeat('a', ChatRequestData::MAX_TEXT + 1)], 'q2' => ['options' => ['q2o1'], 'other' => null]]],
]);

it('refuses a round that was already answered', function (): void {
    $answers = ['q1' => ['options' => ['q1o1'], 'other' => null], 'q2' => ['options' => ['q2o1'], 'other' => null]];
    app(AnswerQuestions::class)->handle($this->round, $this->project->owner, $answers);
    $this->project->messages()->where('status', 'pending')->update(['status' => 'completed']);

    expect(fn () => app(AnswerQuestions::class)->handle($this->round, $this->project->owner, $answers))
        ->toThrow(InvalidAnswers::class);
});

it('keeps the answers in the planning mode of their round', function (): void {
    $this->round->update(['plan_mode' => true]);

    app(AnswerQuestions::class)->handle($this->round, $this->project->owner, [
        'q1' => ['options' => ['q1o1'], 'other' => null],
        'q2' => ['options' => ['q2o1'], 'other' => null],
    ]);

    expect($this->project->messages()->where('role', 'user')->sole()->plan_mode)->toBeTrue();
});
