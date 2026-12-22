<?php

declare(strict_types=1);

use App\Actions\Decks\FailDeckDelivery;
use App\Enums\DeckDeliveryStatus;
use App\Exceptions\Decks\DeliveryFailed;
use App\Models\DeckDelivery;
use Illuminate\Support\Facades\Mail;

it('ends the delivery of a deleted deck without a mail', function (): void {
    Mail::fake();
    $delivery = DeckDelivery::factory()->create();
    $delivery->schedule->project->delete();

    app(FailDeckDelivery::class)->handle($delivery, DeliveryFailed::notPublished());

    expect($delivery->refresh()->status)->toBe(DeckDeliveryStatus::Failed);
    Mail::assertNothingOutgoing();
});
