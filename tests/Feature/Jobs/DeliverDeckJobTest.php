<?php

declare(strict_types=1);

use App\Actions\Decks\DeliverDeck;
use App\Actions\Decks\FailDeckDelivery;
use App\Enums\DeckDeliveryStatus;
use App\Exceptions\Decks\DeliveryUnfinished;
use App\Exceptions\Exports\ExportFailed;
use App\Jobs\DeliverDeckJob;
use App\Mail\DeckDelivered;
use App\Mail\DeckDeliveryFailed;
use App\Models\DeckDelivery;
use App\Models\DeckSchedule;
use App\Models\User;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config()->set('services.exporter.url', 'http://exporter.test');
    config()->set('services.exporter.token', str_repeat('e', 64));
    Mail::fake();
});

function deliveryToAna(bool $published = true): DeckDelivery
{
    $factory = DeckSchedule::factory();
    $schedule = ($published ? $factory->published() : $factory)->create();
    $ana = User::factory()->create();
    $schedule->project->appUsers()->attach($ana);
    $schedule->users()->attach($ana);

    return DeckDelivery::factory()->for($schedule, 'schedule')->create();
}

function runDelivery(DeckDelivery $delivery, int $attempt = 1): DeliverDeckJob
{
    $job = (new DeliverDeckJob($delivery->id))->withFakeQueueInteractions();
    $job->job->attempts = $attempt;
    $job->handle(app(DeliverDeck::class), app(FailDeckDelivery::class));

    return $job;
}

it('tries again ten minutes after a failure, and says why meanwhile', function (): void {
    $delivery = deliveryToAna();
    Http::fake(['exporter.test/export' => Http::response('', 500)]);

    $job = runDelivery($delivery);

    $job->assertReleased(delay: DeliverDeckJob::RETRY_AFTER_SECONDS);
    expect($delivery->refresh()->status)->toBe(DeckDeliveryStatus::Retrying)
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->failure)->not->toBeNull();
    Mail::assertNothingOutgoing();
});

it('sends nothing after the second failure and tells the owner why', function (): void {
    $delivery = deliveryToAna();
    $delivery->update(['status' => DeckDeliveryStatus::Retrying, 'attempts' => 1]);
    Http::fake(['exporter.test/export' => Http::response('', 500)]);

    $job = runDelivery($delivery, attempt: 2);

    $job->assertNotReleased();
    expect($delivery->refresh()->status)->toBe(DeckDeliveryStatus::Failed)
        ->and($delivery->attempts)->toBe(2);
    Mail::assertNotSent(DeckDelivered::class);
    Mail::assertQueued(DeckDeliveryFailed::class, fn (DeckDeliveryFailed $mail): bool => $mail->hasTo($delivery->schedule->owner->email)
        && str_contains($mail->render(), 'falhou nas 2 tentativas'));
});

it('does not try again what would fail the same way, and tells the owner at once', function (): void {
    $delivery = deliveryToAna(published: false);
    Http::fake();

    $job = runDelivery($delivery);

    $job->assertNotReleased();
    expect($delivery->refresh()->status)->toBe(DeckDeliveryStatus::Failed)
        ->and($delivery->failure)->toContain('não tem versão publicada');
    Mail::assertQueued(DeckDeliveryFailed::class, fn (DeckDeliveryFailed $mail): bool => ! str_contains($mail->render(), 'tentativas'));
});

it('does not try again a deck the export cannot draw', function (): void {
    $delivery = deliveryToAna();
    Http::fake(['exporter.test/export' => Http::response(['error' => 'unsupported_deck'], 422)]);

    $job = runDelivery($delivery);

    $job->assertNotReleased();
    expect($delivery->refresh()->status)->toBe(DeckDeliveryStatus::Failed)
        ->and($delivery->failure)->toBe(ExportFailed::unsupportedDeck()->getMessage());
});

it('leaves a delivery that already ended as it was', function (DeckDeliveryStatus $status): void {
    $delivery = deliveryToAna();
    $delivery->update(['status' => $status]);
    Http::fake();

    runDelivery($delivery);

    expect($delivery->refresh()->status)->toBe($status)
        ->and($delivery->attempts)->toBe(0);
    Http::assertNothingSent();
})->with([DeckDeliveryStatus::Sent, DeckDeliveryStatus::Failed]);

it('fails a delivery that ran out of time and tells the owner', function (): void {
    $delivery = deliveryToAna();

    (new DeliverDeckJob($delivery->id))->failed(new TimeoutExceededException);

    expect($delivery->refresh()->status)->toBe(DeckDeliveryStatus::Failed)
        ->and($delivery->failure)->toContain('tempo limite');
    Mail::assertQueued(DeckDeliveryFailed::class);
});

it('hands the recipients left to a new job when the mailing runs out of time', function (): void {
    $delivery = deliveryToAna();
    $this->mock(DeliverDeck::class)->shouldReceive('handle')->andThrow(new DeliveryUnfinished);
    Queue::fake([DeliverDeckJob::class]);

    runDelivery($delivery, attempt: 2);

    Queue::assertPushed(DeliverDeckJob::class, fn (DeliverDeckJob $job): bool => $job->deliveryId === $delivery->id);
    expect($delivery->refresh()->status->isFinal())->toBeFalse();
    Mail::assertNotSent(DeckDeliveryFailed::class);
});
