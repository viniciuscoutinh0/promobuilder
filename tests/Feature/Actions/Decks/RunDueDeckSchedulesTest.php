<?php

declare(strict_types=1);

use App\Actions\Decks\RunDueDeckSchedules;
use App\Enums\DeckDeliveryStatus;
use App\Enums\DeckFrequency;
use App\Jobs\DeliverDeckJob;
use App\Models\DeckDelivery;
use App\Models\DeckSchedule;
use Illuminate\Support\Facades\Queue;

it('starts the deliveries that are due and moves their schedules to the next run', function (): void {
    Queue::fake([DeliverDeckJob::class]);
    $this->travelTo('2026-12-14 11:00:00');
    $due = DeckSchedule::factory()->create(['frequency' => DeckFrequency::Weekly, 'weekday' => 1, 'time' => '08:00', 'next_run_at' => now()->subMinute()]);
    $later = DeckSchedule::factory()->create(['next_run_at' => now()->addHour()]);

    $started = app(RunDueDeckSchedules::class)->handle();

    expect($started)->toBe(1)
        ->and($due->deliveries()->sole()->requested_by)->toBeNull()
        ->and($due->refresh()->next_run_at->toIso8601String())->toBe('2026-12-21T11:00:00+00:00')
        ->and($later->deliveries()->count())->toBe(0);
    Queue::assertPushed(DeliverDeckJob::class, 1);
});

it('skips the run of a schedule whose delivery is still on its way, and moves it on', function (): void {
    Queue::fake([DeliverDeckJob::class]);
    $this->travelTo('2026-12-14 11:00:00');
    $schedule = DeckSchedule::factory()->create(['frequency' => DeckFrequency::Daily, 'time' => '08:00', 'next_run_at' => now()->subMinute()]);
    DeckDelivery::factory()->for($schedule, 'schedule')->create(['status' => DeckDeliveryStatus::Retrying]);

    $started = app(RunDueDeckSchedules::class)->handle();

    expect($started)->toBe(0)
        ->and($schedule->deliveries()->count())->toBe(1)
        ->and($schedule->refresh()->next_run_at->toIso8601String())->toBe('2026-12-15T11:00:00+00:00');
    Queue::assertNothingPushed();
});
