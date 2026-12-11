<?php

declare(strict_types=1);

use App\Actions\Decks\FailLostDeckDeliveries;
use App\Enums\DeckDeliveryStatus;
use App\Mail\DeckDeliveryFailed;
use App\Models\DeckDelivery;
use App\Models\DeckSchedule;
use Illuminate\Support\Facades\Mail;

it('fails a delivery that waited too long and tells the owner', function (): void {
    Mail::fake();
    $schedule = DeckSchedule::factory()->create();
    $lost = DeckDelivery::factory()->for($schedule, 'schedule')->create(['status' => DeckDeliveryStatus::Retrying]);
    $this->travel(FailLostDeckDeliveries::afterMinutes() + 1)->minutes();
    $recent = DeckDelivery::factory()->for($schedule, 'schedule')->create();
    $sent = DeckDelivery::factory()->for($schedule, 'schedule')->create(['status' => DeckDeliveryStatus::Sent, 'updated_at' => now()->subDay()]);

    $failed = app(FailLostDeckDeliveries::class)->handle();

    expect($failed)->toBe(1)
        ->and($lost->refresh()->status)->toBe(DeckDeliveryStatus::Failed)
        ->and($lost->failure)->toContain('se perdeu')
        ->and($recent->refresh()->status)->toBe(DeckDeliveryStatus::Pending)
        ->and($sent->refresh()->status)->toBe(DeckDeliveryStatus::Sent);
    Mail::assertQueued(DeckDeliveryFailed::class, fn (DeckDeliveryFailed $mail): bool => $mail->hasTo($schedule->owner->email) && $mail->delivery->is($lost));
});

it('gives a delivery still waiting in the queue the time of the runs ahead of it', function (): void {
    Mail::fake();
    $waiting = DeckDelivery::factory()->for(DeckSchedule::factory(), 'schedule')->create();

    $this->travel(FailLostDeckDeliveries::afterMinutes() + 1)->minutes();
    app(FailLostDeckDeliveries::class)->handle();
    expect($waiting->refresh()->status)->toBe(DeckDeliveryStatus::Pending);

    $this->travel(FailLostDeckDeliveries::queuedAfterMinutes())->minutes();
    app(FailLostDeckDeliveries::class)->handle();
    expect($waiting->refresh()->status)->toBe(DeckDeliveryStatus::Failed);
});
