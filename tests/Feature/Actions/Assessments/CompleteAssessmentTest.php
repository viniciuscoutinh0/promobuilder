<?php

declare(strict_types=1);

use App\Actions\Assessments\CompleteAssessment;
use App\Data\Youtube\RecommendedVideoData;
use App\Data\Youtube\YoutubeVideoData;
use App\Enums\AiLevel;
use App\Enums\NakanoTransactionKind;
use App\Exceptions\Assessments\UnknownVideo;
use App\Models\AiAssessment;

it('finishes the assessment with its conclusion', function (): void {
    $assessment = AiAssessment::factory()->create();

    app(CompleteAssessment::class)->handle($assessment, AiLevel::Advanced, 'Cria agentes.', 'Dados', []);

    expect($assessment->refresh())
        ->level->toBe(AiLevel::Advanced)
        ->reason->toBe('Cria agentes.')
        ->interest->toBe('Dados')
        ->isFinished()->toBeTrue();
});

it('stores the recommended videos as their search found them, with the tip', function (): void {
    $video = new YoutubeVideoData('abc', 'Prompts', 'Canal', null);
    $assessment = AiAssessment::factory()->create(['found_videos' => ['abc' => $video]]);

    app(CompleteAssessment::class)->handle($assessment, AiLevel::Beginner, 'Começando.', 'Apps', [['id' => 'abc', 'theme' => 'Prompting', 'tip' => 'Crie um formulário.']]);

    expect($assessment->refresh()->videos)->toEqual([new RecommendedVideoData($video, 'Prompting', 'Crie um formulário.')]);
});

it('refuses a video no search of the assessment found', function (): void {
    $assessment = AiAssessment::factory()->create(['found_videos' => []]);

    expect(fn () => app(CompleteAssessment::class)->handle($assessment, AiLevel::Beginner, 'x', 'y', [['id' => 'invented', 'theme' => 'Prompting', 'tip' => 'z']]))
        ->toThrow(UnknownVideo::class)
        ->and($assessment->refresh()->isFinished())->toBeFalse();
});

it('gives nakanos for the person\'s first conclusion only', function (): void {
    $assessment = AiAssessment::factory()->create();
    $balance = $assessment->user->nakanos;

    app(CompleteAssessment::class)->handle($assessment, AiLevel::Beginner, 'x', 'y', []);
    $again = AiAssessment::factory()->for($assessment->user)->create();
    app(CompleteAssessment::class)->handle($again, AiLevel::Advanced, 'x', 'y', []);

    expect($assessment->user->refresh()->nakanos)->toBe($balance + AiAssessment::REWARD_NAKANOS)
        ->and($assessment->user->nakanoTransactions()->sole())
        ->kind->toBe(NakanoTransactionKind::AiAssessment)
        ->amount->toBe(AiAssessment::REWARD_NAKANOS);
});

it('gives nakanos to a first conclusion after one that ended without a level', function (): void {
    $unfinished = AiAssessment::factory()->create(['finished_at' => now()]);
    $assessment = AiAssessment::factory()->for($unfinished->user)->create();

    app(CompleteAssessment::class)->handle($assessment, AiLevel::Beginner, 'x', 'y', []);

    expect($assessment->user->nakanoTransactions()->sole()->amount)->toBe(AiAssessment::REWARD_NAKANOS);
});

it('pays the reward once when the same assessment is completed twice', function (): void {
    $assessment = AiAssessment::factory()->create();

    app(CompleteAssessment::class)->handle($assessment, AiLevel::Beginner, 'Começando.', 'Apps', []);
    app(CompleteAssessment::class)->handle($assessment->refresh(), AiLevel::Advanced, 'Outra conclusão.', 'Dados', []);

    expect($assessment->user->nakanoTransactions()->sole()->amount)->toBe(AiAssessment::REWARD_NAKANOS)
        ->and($assessment->refresh())->level->toBe(AiLevel::Beginner)->reason->toBe('Começando.');
});
