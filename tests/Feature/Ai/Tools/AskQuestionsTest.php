<?php

declare(strict_types=1);

use App\Ai\Interview\Interview;
use App\Ai\Tools\AskQuestions;
use App\Data\Chat\InterviewData;
use App\Data\Chat\QuestionData;
use Laravel\Ai\Tools\Request;

function questionRound(array $overrides = []): array
{
    return [[
        'title' => 'Quem usa o app?',
        'type' => 'single',
        'options' => [
            ['label' => 'Só a equipe da loja', 'description' => 'Acesso restrito aos funcionários.', 'recommended' => true],
            ['label' => 'Toda a empresa', 'description' => 'Qualquer pessoa com login Promofarma.', 'recommended' => false],
        ],
        ...$overrides,
    ]];
}

it('records a valid round and tells the agent to stop', function (): void {
    $interview = new Interview(new InterviewData(allowed: true));

    $result = (new AskQuestions($interview))->handle(new Request(['questions' => questionRound()]));

    expect($result)->toContain('Questions sent')
        ->and($interview->asked())->toBeTrue()
        ->and(array_map(fn (QuestionData $question): array => $question->toArray(), $interview->questions()))->toBe([[
            'id' => 'q1',
            'title' => 'Quem usa o app?',
            'type' => 'single',
            'options' => [
                ['id' => 'q1o1', 'label' => 'Só a equipe da loja', 'description' => 'Acesso restrito aos funcionários.', 'recommended' => true],
                ['id' => 'q1o2', 'label' => 'Toda a empresa', 'description' => 'Qualquer pessoa com login Promofarma.', 'recommended' => false],
            ],
        ]]);
});

it('refuses rounds the questionnaire cannot show, so the agent fixes them', function (array $questions, string $error): void {
    $interview = new Interview(new InterviewData(allowed: true));

    $result = (new AskQuestions($interview))->handle(new Request(['questions' => $questions]));

    expect($result)->toStartWith('Error:')->toContain($error)
        ->and($interview->asked())->toBeFalse();
})->with([
    'no questions' => [[], 'questions'],
    'too many questions' => [array_merge(...array_fill(0, InterviewData::MAX_QUESTIONS + 1, questionRound())), 'questions'],
    'one option' => [questionRound(['options' => [['label' => 'A', 'description' => 'a', 'recommended' => true]]]), 'options'],
    'too many options' => [questionRound(['options' => array_fill(0, InterviewData::MAX_OPTIONS + 1, ['label' => 'A', 'description' => 'a', 'recommended' => true])]), 'options'],
    'no recommendation' => [questionRound(['options' => [['label' => 'A', 'description' => 'a', 'recommended' => false], ['label' => 'B', 'description' => 'b', 'recommended' => false]]]), 'recommend'],
    'two recommended in a single choice' => [questionRound(['options' => [['label' => 'A', 'description' => 'a', 'recommended' => true], ['label' => 'B', 'description' => 'b', 'recommended' => true]]]), 'exactly one'],
    'unknown type' => [questionRound(['type' => 'text']), 'single or multiple'],
    'empty title' => [questionRound(['title' => ' ']), 'title'],
]);

it('accepts several recommended options in a multiple choice question', function (): void {
    $interview = new Interview(new InterviewData(allowed: true));
    $questions = questionRound(['type' => 'multiple', 'options' => [
        ['label' => 'Cadastro', 'description' => 'Tela de cadastro.', 'recommended' => true],
        ['label' => 'Relatório', 'description' => 'Tela de relatório.', 'recommended' => true],
    ]]);

    (new AskQuestions($interview))->handle(new Request(['questions' => $questions]));

    expect($interview->asked())->toBeTrue();
});

it('allows a single round per run', function (): void {
    $interview = new Interview(new InterviewData(allowed: true));
    $tool = new AskQuestions($interview);
    $tool->handle(new Request(['questions' => questionRound()]));

    expect($tool->handle(new Request(['questions' => questionRound(['title' => 'Outra?'])])))->toStartWith('Error:')
        ->and($interview->questions()[0]->title)->toBe('Quem usa o app?');
});
