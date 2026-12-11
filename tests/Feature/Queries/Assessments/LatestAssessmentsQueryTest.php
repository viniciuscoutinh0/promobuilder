<?php

declare(strict_types=1);

use App\Enums\AiLevel;
use App\Models\AiAssessment;
use App\Models\User;
use App\Queries\Assessments\LatestAssessmentsQuery;

it('lists each person\'s latest finished assessment, newest first', function (): void {
    $user = User::factory()->create();
    AiAssessment::factory()->for($user)->finished(AiLevel::Beginner)->create(['finished_at' => now()->subDays(5)]);
    $latest = AiAssessment::factory()->for($user)->finished(AiLevel::Advanced)->create(['finished_at' => now()->subDay()]);
    AiAssessment::factory()->for($user)->create();
    $other = AiAssessment::factory()->finished(AiLevel::Intermediate)->create(['finished_at' => now()]);

    expect(app(LatestAssessmentsQuery::class)->handle(null)->pluck('id')->all())->toBe([$other->id, $latest->id]);
});

it('filters by level', function (): void {
    AiAssessment::factory()->finished(AiLevel::Beginner)->create();
    $advanced = AiAssessment::factory()->finished(AiLevel::Advanced)->create();

    expect(app(LatestAssessmentsQuery::class)->handle(AiLevel::Advanced)->pluck('id')->all())->toBe([$advanced->id]);
});

it('does not count an older level once the person got another', function (): void {
    $user = User::factory()->create();
    AiAssessment::factory()->for($user)->finished(AiLevel::Beginner)->create();
    AiAssessment::factory()->for($user)->finished(AiLevel::Advanced)->create();

    expect(app(LatestAssessmentsQuery::class)->handle(AiLevel::Beginner)->total())->toBe(0);
});
