<?php

declare(strict_types=1);

use App\Actions\Decks\StartDeckDelivery;
use App\Enums\DeckDeliveryStatus;
use App\Exceptions\Decks\DeliveryInFlight;
use App\Jobs\DeliverDeckJob;
use App\Models\DeckDelivery;
use App\Models\DeckSchedule;
use Illuminate\Support\Facades\Queue;

it('starts a new delivery by hand and queues it', function (): void {
    Queue::fake([DeliverDeckJob::class]);
    $schedule = DeckSchedule::factory()->create();
    DeckDelivery::factory()->for($schedule, 'schedule')->create(['status' => DeckDeliveryStatus::Sent]);

    $delivery = app(StartDeckDelivery::class)->handle($schedule, $schedule->owner);

    expect($delivery->status)->toBe(DeckDeliveryStatus::Pending)
        ->and($delivery->requested_by)->toBe($schedule->owner_id)
        ->and($schedule->deliveries()->count())->toBe(2);
    Queue::assertPushedOn(DeliverDeckJob::QUEUE, DeliverDeckJob::class, fn (DeliverDeckJob $job): bool => $job->deliveryId === $delivery->id);
});

it('refuses to start a delivery while another is on its way', function (DeckDeliveryStatus $status): void {
    Queue::fake([DeliverDeckJob::class]);
    $schedule = DeckSchedule::factory()->create();
    DeckDelivery::factory()->for($schedule, 'schedule')->create(['status' => $status]);

    expect(fn () => app(StartDeckDelivery::class)->handle($schedule, $schedule->owner))->toThrow(DeliveryInFlight::class);
    expect($schedule->deliveries()->count())->toBe(1);
    Queue::assertNothingPushed();
})->with(DeckDeliveryStatus::inFlight());
