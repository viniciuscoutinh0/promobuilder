<?php

declare(strict_types=1);

use App\Actions\Decks\DeliverDeck;
use App\Actions\Decks\ResendDeckDelivery;
use App\Actions\Publishing\PublishVersion;
use App\Enums\AppAccess;
use App\Enums\DeckDeliveryStatus;
use App\Enums\ProjectRole;
use App\Exceptions\Decks\DeliveryInFlight;
use App\Jobs\DeliverDeckJob;
use App\Mail\DeckDelivered;
use App\Mail\DeckDeliveryFailed;
use App\Models\DeckDelivery;
use App\Models\DeckSchedule;
use App\Models\Group;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\Version;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    config()->set('services.exporter.url', 'http://exporter.test');
    config()->set('services.exporter.token', str_repeat('e', 64));
    Mail::fake();
});

function scheduledDeck(bool $published = true): DeckSchedule
{
    $project = Project::factory()->deck()->create(['slug' => 'resultado', 'name' => 'Resultado semanal', 'app_access' => AppAccess::Restricted]);

    if ($published) {
        app(PublishVersion::class)->handle(Version::factory()->for($project)->create(['number' => 2]), $project->owner);
    }

    return DeckSchedule::factory()->for($project->refresh())->create(['owner_id' => $project->owner_id, 'formats' => ['pptx', 'pdf']]);
}

function deliver(DeckSchedule $schedule): DeckDelivery
{
    $delivery = $schedule->deliveries()->create(['status' => DeckDeliveryStatus::Pending]);
    DeliverDeckJob::dispatch($delivery->id);

    return $delivery->refresh();
}

it('sends the same files to every recipient who may open the deck, exported once with the owner\'s access', function (): void {
    $schedule = scheduledDeck();
    $project = $schedule->project;
    $ana = User::factory()->create(['email' => 'ana@promofarma.com.br']);
    $bia = User::factory()->create(['email' => 'bia@promofarma.com.br']);
    $gone = User::factory()->create(['email' => 'gone@promofarma.com.br']);
    $group = Group::factory()->create();
    $group->users()->attach([$bia->id, $ana->id]);
    $project->appUsers()->attach($ana);
    $project->appGroups()->attach($group);
    $schedule->users()->attach([$ana->id, $gone->id]);
    $schedule->groups()->attach($group);
    $tokens = [];
    Http::fake(['exporter.test/export' => function (Request $request) use (&$tokens) {
        $tokens[] = $request['token'];

        return Http::response(strtoupper($request['format']).'-FILE');
    }]);

    $delivery = deliver($schedule);

    expect($delivery->status)->toBe(DeckDeliveryStatus::Sent)
        ->and($delivery->recipients)->toBe(2)
        ->and($delivery->version_id)->toBe($project->published_version_id)
        ->and($delivery->delivered_at)->not->toBeNull();
    Http::assertSentCount(2);
    Mail::assertSent(DeckDelivered::class, 2);
    Mail::assertSent(DeckDelivered::class, fn (DeckDelivered $mail): bool => $mail->hasTo('ana@promofarma.com.br')
        && count($mail->attachments()) === 2
        && str_contains($mail->render(), route('apps.open', ['project' => 'resultado'])));
    Mail::assertNotSent(DeckDelivered::class, fn (DeckDelivered $mail): bool => $mail->hasTo('gone@promofarma.com.br'));
});

it('tries again ten minutes after a failure', function (): void {
    Bus::fake([DeliverDeckJob::class]);
    $schedule = scheduledDeck();
    Http::fake(['exporter.test/export' => Http::response('{"error":"boom"}', 500)]);
    $delivery = $schedule->deliveries()->create(['status' => DeckDeliveryStatus::Pending]);

    (new DeliverDeckJob($delivery->id))->handle(app(DeliverDeck::class));

    expect($delivery->refresh()->status)->toBe(DeckDeliveryStatus::Retrying)
        ->and($delivery->attempts)->toBe(1);
    Bus::assertDispatched(DeliverDeckJob::class, fn (DeliverDeckJob $job): bool => $job->delay !== null && now()->diffInMinutes($job->delay) >= 9);
    Mail::assertNothingSent();
});

it('sends nothing after a second failure and tells the owner why', function (): void {
    $schedule = scheduledDeck();
    $ana = User::factory()->create();
    $schedule->project->appUsers()->attach($ana);
    $schedule->users()->attach($ana);
    Http::fake(['exporter.test/export' => Http::response('{"error":"A exportação passou do tempo limite."}', 504)]);

    $delivery = deliver($schedule);

    expect($delivery->status)->toBe(DeckDeliveryStatus::Failed)
        ->and($delivery->attempts)->toBe(2)
        ->and($delivery->failure)->toContain('120 segundos');
    Mail::assertNotSent(DeckDelivered::class);
    Mail::assertQueued(DeckDeliveryFailed::class, fn (DeckDeliveryFailed $mail): bool => $mail->hasTo($schedule->owner->email));
});

it('delivers nothing from a deck with no published version, and says so', function (): void {
    $schedule = scheduledDeck(published: false);
    Http::fake();

    $delivery = deliver($schedule);

    expect($delivery->status)->toBe(DeckDeliveryStatus::Failed)
        ->and($delivery->failure)->toContain('não tem versão publicada');
    Http::assertNothingSent();
    Mail::assertNotSent(DeckDelivered::class);
});

it('fails when no recipient may open the deck any more', function (): void {
    $schedule = scheduledDeck();
    $schedule->users()->attach(User::factory()->create());
    Http::fake(['exporter.test/export' => Http::response('FILE')]);

    $delivery = deliver($schedule);

    expect($delivery->status)->toBe(DeckDeliveryStatus::Failed)
        ->and($delivery->failure)->toContain('Nenhum destinatário');
});

it('sends a new delivery with fresh data when asked by hand', function (): void {
    $schedule = scheduledDeck();
    $ana = User::factory()->create();
    $schedule->project->appUsers()->attach($ana);
    $schedule->users()->attach($ana);
    Http::fake(['exporter.test/export' => Http::response('FILE')]);
    $first = deliver($schedule);

    $again = app(ResendDeckDelivery::class)->handle($schedule, $schedule->owner);

    expect($again->id)->not->toBe($first->id)
        ->and($again->refresh()->status)->toBe(DeckDeliveryStatus::Sent)
        ->and($again->requested_by)->toBe($schedule->owner_id);
    Http::assertSentCount(4);
});

it('starts the deliveries that are due and moves their schedules to the next run', function (): void {
    Bus::fake([DeliverDeckJob::class]);
    $this->travelTo('2026-12-14 11:00:00');
    $due = scheduledDeck();
    $due->update(['frequency' => 'weekly', 'weekday' => 1, 'time' => '08:00', 'next_run_at' => now()->subMinute()]);
    $later = DeckSchedule::factory()->create(['next_run_at' => now()->addHour()]);

    $this->artisan('promobuilder:run-deck-schedules')->assertSuccessful();

    expect($due->deliveries()->count())->toBe(1)
        ->and($due->refresh()->next_run_at->toIso8601String())->toBe('2026-12-21T11:00:00+00:00')
        ->and($later->deliveries()->count())->toBe(0);
    Bus::assertDispatchedTimes(DeliverDeckJob::class, 1);
});

it('skips on the retry the recipients who already got a delivery that failed halfway', function (): void {
    $schedule = scheduledDeck();
    [$ana, $bia] = User::factory()->count(2)->create();
    $schedule->project->appUsers()->attach([$ana->id, $bia->id]);
    $schedule->users()->attach([$ana->id, $bia->id]);
    Http::fake(['exporter.test/export' => Http::response('FILE')]);
    $delivery = $schedule->deliveries()->create(['status' => DeckDeliveryStatus::Retrying, 'attempts' => 1, 'sent_to' => [$ana->id]]);

    DeliverDeckJob::dispatch($delivery->id);

    expect($delivery->refresh()->status)->toBe(DeckDeliveryStatus::Sent)
        ->and($delivery->recipients)->toBe(2);
    Mail::assertSent(DeckDelivered::class, 1);
    Mail::assertSent(DeckDelivered::class, fn (DeckDelivered $mail): bool => $mail->hasTo($bia->email));
});

it('fails when the owner no longer edits the deck', function (): void {
    $schedule = scheduledDeck();
    $editor = ProjectMember::factory()->for($schedule->project)->create();
    $schedule->update(['owner_id' => $editor->user_id]);
    $editor->update(['role' => ProjectRole::Viewer]);
    $schedule->users()->attach($schedule->project->owner_id);
    Http::fake();

    $delivery = deliver($schedule);

    expect($delivery->status)->toBe(DeckDeliveryStatus::Failed)
        ->and($delivery->failure)->toContain('não pode mais cuidar');
    Http::assertNothingSent();
});

it('refuses to send by hand while a delivery is on its way', function (): void {
    $schedule = scheduledDeck();
    $schedule->deliveries()->create(['status' => DeckDeliveryStatus::Retrying]);

    app(ResendDeckDelivery::class)->handle($schedule, $schedule->owner);
})->throws(DeliveryInFlight::class);

it('marks as failed a delivery that waited too long', function (): void {
    $schedule = scheduledDeck();
    $lost = $schedule->deliveries()->create(['status' => DeckDeliveryStatus::Pending]);
    $this->travel(31)->minutes();

    $this->artisan('promobuilder:run-deck-schedules')->assertSuccessful();

    expect($lost->refresh()->status)->toBe(DeckDeliveryStatus::Failed)
        ->and($lost->failure)->toContain('se perdeu');
});
