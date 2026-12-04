<?php

declare(strict_types=1);

use App\Models\Message;
use App\Services\Chat\CancellationSignal;

it('tells whether the person asked to stop this answer', function (): void {
    $stopped = Message::factory()->assistant()->pending()->create();
    $other = Message::factory()->assistant()->pending()->create();

    $signal = app(CancellationSignal::class);

    $signal->raise($stopped);

    expect($signal->raised($stopped))->toBeTrue()
        ->and($signal->raised($other))->toBeFalse();
});

it('forgets the request once the run is over', function (): void {
    $answer = Message::factory()->assistant()->pending()->create();
    $signal = app(CancellationSignal::class);

    $signal->raise($answer);
    $signal->clear($answer);

    expect($signal->raised($answer))->toBeFalse();
});
