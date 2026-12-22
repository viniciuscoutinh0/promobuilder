<?php

declare(strict_types=1);

use App\Actions\Decks\FailLostDeckDeliveries;
use App\Enums\DeckDeliveryStatus;
use App\Jobs\DeliverDeckJob;
use App\Models\DeckDelivery;
use App\Models\DeckSchedule;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

it('fails the lost delivery first, so its schedule starts the run that is due', function (): void {
    Queue::fake([DeliverDeckJob::class]);
    Mail::fake();
    $schedule = DeckSchedule::factory()->create();
    $lost = DeckDelivery::factory()->for($schedule, 'schedule')->create();
    $this->travel(FailLostDeckDeliveries::queuedAfterMinutes() + 1)->minutes();
    $schedule->update(['next_run_at' => now()->subMinute()]);

    $this->artisan('promobuilder:run-deck-schedules')->assertSuccessful();

    expect($lost->refresh()->status)->toBe(DeckDeliveryStatus::Failed)
        ->and($schedule->deliveries()->inFlight()->count())->toBe(1);
    Queue::assertPushed(DeliverDeckJob::class, 1);
});

it('starts nothing for a deleted deck', function (): void {
    Queue::fake([DeliverDeckJob::class]);
    $schedule = DeckSchedule::factory()->create(['next_run_at' => now()->subMinute()]);
    $schedule->project->delete();

    $this->artisan('promobuilder:run-deck-schedules')->assertSuccessful();

    expect($schedule->deliveries()->count())->toBe(0);
});
