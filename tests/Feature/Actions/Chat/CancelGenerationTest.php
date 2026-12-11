<?php

declare(strict_types=1);

use App\Actions\Chat\CancelGeneration;
use App\Enums\MessageStatus;
use App\Events\GenerationUpdated;
use App\Models\Message;
use App\Services\Chat\CancellationSignal;
use Illuminate\Support\Facades\Event;

beforeEach(fn () => Event::fake([GenerationUpdated::class]));

it('cancels a queued answer at once and tells the people watching', function (): void {
    $answer = Message::factory()->assistant()->pending()->create();

    // No run will ever clear a flag for it: the project must not stay busy.
    expect(app(CancelGeneration::class)->handle($answer))->toBeTrue()
        ->and($answer->refresh()->status)->toBe(MessageStatus::Cancelled)
        ->and(app(CancellationSignal::class)->raised($answer))->toBeFalse();
    Event::assertDispatched(GenerationUpdated::class, fn (GenerationUpdated $event): bool => $event->update->status === MessageStatus::Cancelled);
});

it('cancels a running answer, which the run notices at its next event', function (): void {
    $answer = Message::factory()->assistant()->create(['status' => MessageStatus::Running]);

    app(CancelGeneration::class)->handle($answer);

    expect($answer->refresh()->status)->toBe(MessageStatus::Cancelled)
        ->and(app(CancellationSignal::class)->raised($answer))->toBeTrue();
});

it('leaves a finished answer alone', function (): void {
    $answer = Message::factory()->assistant()->create(['status' => MessageStatus::Completed]);

    expect(app(CancelGeneration::class)->handle($answer))->toBeFalse()
        ->and($answer->refresh()->status)->toBe(MessageStatus::Completed)
        ->and(app(CancellationSignal::class)->raised($answer))->toBeFalse();
    Event::assertNotDispatched(GenerationUpdated::class);
});

it('keeps the run flagged when the person presses stop twice', function (): void {
    $answer = Message::factory()->assistant()->create(['status' => MessageStatus::Running]);

    app(CancelGeneration::class)->handle($answer);

    expect(app(CancelGeneration::class)->handle($answer))->toBeFalse()
        ->and(app(CancellationSignal::class)->raised($answer))->toBeTrue();
});
