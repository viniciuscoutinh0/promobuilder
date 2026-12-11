<?php

declare(strict_types=1);

use App\Models\AiSettings;
use App\Queries\Assessments\AssessmentsAvailableQuery;

it('is available with a model and the YouTube key', function (): void {
    AiSettings::factory()->create();
    config()->set('services.youtube.key', 'key');

    expect(app(AssessmentsAvailableQuery::class)->handle())->toBeTrue();
});

it('is not available without the YouTube key', function (): void {
    AiSettings::factory()->create();
    config()->set('services.youtube.key', null);

    expect(app(AssessmentsAvailableQuery::class)->handle())->toBeFalse();
});

it('is not available without a model', function (): void {
    AiSettings::factory()->empty()->create();
    config()->set('services.youtube.key', 'key');

    expect(app(AssessmentsAvailableQuery::class)->handle())->toBeFalse();
});
