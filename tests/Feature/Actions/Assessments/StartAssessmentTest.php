<?php

declare(strict_types=1);

use App\Actions\Assessments\StartAssessment;
use App\Models\AiAssessment;
use App\Models\User;

it('starts a new assessment after a finished one, keeping the old one', function (): void {
    $finished = AiAssessment::factory()->finished()->create();

    $assessment = app(StartAssessment::class)->handle($finished->user);

    expect($assessment->id)->not->toBe($finished->id)
        ->and($assessment->isFinished())->toBeFalse()
        ->and($finished->fresh())->not->toBeNull();
});

it('returns the open assessment instead of starting another', function (): void {
    $open = AiAssessment::factory()->create();

    expect(app(StartAssessment::class)->handle($open->user)->id)->toBe($open->id)
        ->and(AiAssessment::query()->count())->toBe(1);
});

it('starts the first assessment of a person', function (): void {
    $user = User::factory()->create();

    expect(app(StartAssessment::class)->handle($user)->user_id)->toBe($user->id);
});
