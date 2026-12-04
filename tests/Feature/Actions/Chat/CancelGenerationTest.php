<?php

declare(strict_types=1);

use App\Actions\Chat\CancelGeneration;
use App\Enums\MessageStatus;
use App\Events\GenerationUpdated;
use App\Models\Message;
use App\Queries\Chat\CancellationRequestedQuery;
use Illuminate\Support\Facades\Event;

beforeEach(fn () => Event::fake([GenerationUpdated::class]));

it('cancels a queued answer at once and tells the people watching', function (): void {
    $answer = Message::factory()->assistant()->pending()->create();

    expect(app(CancelGeneration::class)->handle($answer))->toBeTrue()
        ->and($answer->refresh()->status)->toBe(MessageStatus::Cancelled)
        ->and(app(CancellationRequestedQuery::class)->handle($answer))->toBeTrue();
    Event::assertDispatched(GenerationUpdated::class, fn (GenerationUpdated $event): bool => $event->update->status === MessageStatus::Cancelled);
});

it('cancels a running answer, which the run notices at its next event', function (): void {
    $answer = Message::factory()->assistant()->create(['status' => MessageStatus::Running]);

    app(CancelGeneration::class)->handle($answer);

    expect($answer->refresh()->status)->toBe(MessageStatus::Cancelled)
        ->and(app(CancellationRequestedQuery::class)->handle($answer))->toBeTrue();
});

it('leaves a finished answer alone', function (): void {
    $answer = Message::factory()->assistant()->create(['status' => MessageStatus::Completed]);

    expect(app(CancelGeneration::class)->handle($answer))->toBeFalse()
        ->and($answer->refresh()->status)->toBe(MessageStatus::Completed);
    Event::assertNotDispatched(GenerationUpdated::class);
});
