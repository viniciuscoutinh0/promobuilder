<?php

declare(strict_types=1);

use App\Actions\Chat\CancelGeneration;
use App\Models\Message;
use App\Queries\Chat\CancellationRequestedQuery;

it('tells whether the person asked to stop this answer', function (): void {
    $stopped = Message::factory()->assistant()->pending()->create();
    $other = Message::factory()->assistant()->pending()->create();

    app(CancelGeneration::class)->handle($stopped);

    expect(app(CancellationRequestedQuery::class)->handle($stopped))->toBeTrue()
        ->and(app(CancellationRequestedQuery::class)->handle($other))->toBeFalse();
});
