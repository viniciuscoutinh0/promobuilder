<?php

declare(strict_types=1);

use App\Actions\Assessments\CompleteAssessment;
use App\Data\Youtube\RecommendedVideoData;
use App\Data\Youtube\YoutubeVideoData;
use App\Enums\AiLevel;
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

    app(CompleteAssessment::class)->handle($assessment, AiLevel::Beginner, 'Começando.', 'Apps', [['id' => 'abc', 'tip' => 'Crie um formulário.']]);

    expect($assessment->refresh()->videos)->toEqual([new RecommendedVideoData($video, 'Crie um formulário.')]);
});

it('refuses a video no search of the assessment found', function (): void {
    $assessment = AiAssessment::factory()->create(['found_videos' => []]);

    expect(fn () => app(CompleteAssessment::class)->handle($assessment, AiLevel::Beginner, 'x', 'y', [['id' => 'invented', 'tip' => 'z']]))
        ->toThrow(UnknownVideo::class)
        ->and($assessment->refresh()->isFinished())->toBeFalse();
});
