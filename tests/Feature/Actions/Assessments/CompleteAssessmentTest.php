<?php

declare(strict_types=1);

use App\Actions\Assessments\CompleteAssessment;
use App\Enums\AiLevel;
use App\Models\AiAssessment;

it('finishes the assessment with its conclusion', function (): void {
    $assessment = AiAssessment::factory()->create();

    app(CompleteAssessment::class)->handle($assessment, AiLevel::Advanced, 'Cria agentes.', 'Dados');

    expect($assessment->refresh())
        ->level->toBe(AiLevel::Advanced)
        ->reason->toBe('Cria agentes.')
        ->interest->toBe('Dados')
        ->isFinished()->toBeTrue();
});
