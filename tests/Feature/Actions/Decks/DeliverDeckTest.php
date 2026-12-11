<?php

declare(strict_types=1);

use App\Actions\Decks\DeliverDeck;
use App\Enums\AppAccess;
use App\Enums\DeckDeliveryStatus;
use App\Enums\DeckExportFormat;
use App\Enums\ProjectRole;
use App\Exceptions\Decks\DeliveryFailed;
use App\Exceptions\Decks\DeliveryUnfinished;
use App\Exceptions\Exports\ExportFailed;
use App\Mail\DeckDelivered;
use App\Models\DeckDelivery;
use App\Models\DeckSchedule;
use App\Models\Group;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Services\Auth\ExportTokens;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;

beforeEach(function (): void {
    config()->set('services.exporter.url', 'http://exporter.test');
    config()->set('services.exporter.token', str_repeat('e', 64));
    Mail::fake();
});

function deliveryOf(DeckSchedule $schedule, array $attributes = []): DeckDelivery
{
    return DeckDelivery::factory()->for($schedule, 'schedule')->create($attributes);
}

it('sends the same files to every recipient who opens the deck, exported once per format with the owner\'s access', function (): void {
    $project = Project::factory()->deck()->create(['slug' => 'resultado', 'name' => 'Resultado / semanal', 'app_access' => AppAccess::Restricted]);
    $schedule = DeckSchedule::factory()->for($project)->published()->create();
    $ana = User::factory()->create(['email' => 'ana@promofarma.com.br']);
    $bia = User::factory()->create(['email' => 'bia@promofarma.com.br']);
    User::factory()->create(['email' => 'gone@promofarma.com.br']);
    $group = Group::factory()->create();
    $group->users()->attach([$bia->id, $ana->id]);
    $project->appUsers()->attach($ana);
    $project->appGroups()->attach($group);
    $schedule->users()->attach([$ana->id, User::query()->where('email', 'gone@promofarma.com.br')->value('id')]);
    $schedule->groups()->attach($group);
    $requests = [];
    Http::fake(['exporter.test/export' => function (Request $request) use (&$requests) {
        $requests[] = ['format' => $request['format'], 'grant' => app(ExportTokens::class)->find($request['token'])];

        return Http::response(strtoupper($request['format']).'-FILE');
    }]);
    $delivery = deliveryOf($schedule);

    app(DeliverDeck::class)->handle($delivery);

    $delivery->refresh();
    expect($delivery->status)->toBe(DeckDeliveryStatus::Sent)
        ->and($delivery->sent_to)->toBe([$ana->id, $bia->id])
        ->and($delivery->version_id)->toBe($project->refresh()->published_version_id)
        ->and($delivery->delivered_at)->not->toBeNull()
        ->and(array_column($requests, 'format'))->toBe(['pptx', 'pdf'])
        ->and(array_map(fn (array $request): ?int => $request['grant']?->user->id, $requests))->toBe([$project->owner_id, $project->owner_id]);
    Mail::assertSent(DeckDelivered::class, 2);
    Mail::assertSent(DeckDelivered::class, fn (DeckDelivered $mail): bool => $mail->hasTo('ana@promofarma.com.br')
        && collect($mail->attachments())->map(fn ($attachment): string => $attachment->as)->all() === ['Resultado semanal.pptx', 'Resultado semanal.pdf']
        && str_contains($mail->render(), route('apps.open', ['project' => 'resultado'])));
    Mail::assertNotSent(DeckDelivered::class, fn (DeckDelivered $mail): bool => $mail->hasTo('gone@promofarma.com.br'));
});

it('skips the recipients who already got a delivery that failed halfway', function (): void {
    $schedule = DeckSchedule::factory()->published()->create(['formats' => [DeckExportFormat::Pdf]]);
    [$ana, $bia] = User::factory()->count(2)->create();
    $schedule->project->appUsers()->attach([$ana->id, $bia->id]);
    $schedule->users()->attach([$ana->id, $bia->id]);
    Http::fake(['exporter.test/export' => Http::response('FILE')]);
    $delivery = deliveryOf($schedule, ['status' => DeckDeliveryStatus::Retrying, 'sent_to' => [$ana->id]]);

    app(DeliverDeck::class)->handle($delivery);

    expect($delivery->refresh()->status)->toBe(DeckDeliveryStatus::Sent)
        ->and($delivery->sentCount())->toBe(2);
    Mail::assertSent(DeckDelivered::class, 1);
    Mail::assertSent(DeckDelivered::class, fn (DeckDelivered $mail): bool => $mail->hasTo($bia->email));
});

it('stops mailing once its time is up, after at least one recipient, and keeps who got it', function (): void {
    $schedule = DeckSchedule::factory()->published()->create(['formats' => [DeckExportFormat::Pdf]]);
    [$ana, $bia] = User::factory()->count(2)->create();
    $schedule->project->appUsers()->attach([$ana->id, $bia->id]);
    $schedule->users()->attach([$ana->id, $bia->id]);
    Http::fake(['exporter.test/export' => Http::response('FILE')]);
    $delivery = deliveryOf($schedule);

    expect(fn () => app(DeliverDeck::class)->handle($delivery, mailUntil: now()->subSecond()->toImmutable()))->toThrow(DeliveryUnfinished::class);

    expect($delivery->refresh()->sent_to)->toBe([$ana->id])
        ->and($delivery->status)->not->toBe(DeckDeliveryStatus::Sent);
    Mail::assertSent(DeckDelivered::class, 1);
});

it('exports nothing when every recipient already got it', function (): void {
    $schedule = DeckSchedule::factory()->published()->create();
    $ana = User::factory()->create();
    $schedule->project->appUsers()->attach($ana);
    $schedule->users()->attach($ana);
    Http::fake();
    $delivery = deliveryOf($schedule, ['status' => DeckDeliveryStatus::Retrying, 'sent_to' => [$ana->id]]);

    app(DeliverDeck::class)->handle($delivery);

    expect($delivery->refresh()->status)->toBe(DeckDeliveryStatus::Sent);
    Http::assertNothingSent();
    Mail::assertNothingSent();
});

it('fails for good, without exporting, when the delivery cannot go out', function (Closure $setUp, string $message): void {
    $schedule = DeckSchedule::factory()->published()->create();
    $setUp($schedule);
    Http::fake();

    expect(fn () => app(DeliverDeck::class)->handle(deliveryOf($schedule)))
        ->toThrow(fn (DeliveryFailed $exception) => expect($exception->getMessage())->toContain($message)
            ->and($exception->retryable)->toBeFalse());
    Http::assertNothingSent();
})->with([
    'no published version' => [fn (DeckSchedule $schedule) => $schedule->project->update(['published_version_id' => null]), 'não tem versão publicada'],
    'the owner no longer edits the deck' => [function (DeckSchedule $schedule): void {
        $editor = ProjectMember::factory()->for($schedule->project)->create();
        $schedule->update(['owner_id' => $editor->user_id]);
        $editor->update(['role' => ProjectRole::Viewer]);
        $schedule->users()->attach($schedule->project->owner_id);
    }, 'não pode mais cuidar'],
    'the owner left' => [fn (DeckSchedule $schedule) => $schedule->update(['owner_id' => null]), 'Quem salvou o agendamento'],
    'no recipient opens the deck' => [fn (DeckSchedule $schedule) => $schedule->users()->attach(User::factory()->create()), 'Nenhum destinatário'],
]);

it('fails for another try when the export fails', function (): void {
    $schedule = DeckSchedule::factory()->published()->create();
    $schedule->users()->attach($schedule->project->owner_id);
    Http::fake(['exporter.test/export' => Http::response('', 500)]);

    expect(fn () => app(DeliverDeck::class)->handle(deliveryOf($schedule)))
        ->toThrow(fn (DeliveryFailed $exception) => expect($exception->getPrevious())->toBeInstanceOf(ExportFailed::class)
            ->and($exception->getMessage())->toBe($exception->getPrevious()->getMessage())
            ->and($exception->retryable)->toBeTrue());
    Mail::assertNothingSent();
});

it('keeps who already got it when the mail server fails halfway', function (): void {
    $schedule = DeckSchedule::factory()->published()->create(['formats' => [DeckExportFormat::Pdf]]);
    [$ana, $bia] = User::factory()->count(2)->create();
    $schedule->project->appUsers()->attach([$ana->id, $bia->id]);
    $schedule->users()->attach([$ana->id, $bia->id]);
    Http::fake(['exporter.test/export' => Http::response('FILE')]);
    $transport = new class($bia->email) extends AbstractTransport
    {
        /** @var list<string> */
        public array $delivered = [];

        public function __construct(private string $downFor)
        {
            parent::__construct();
        }

        protected function doSend(SentMessage $message): void
        {
            $to = array_map(fn (Address $address): string => $address->getAddress(), $message->getEnvelope()->getRecipients());

            if (in_array($this->downFor, $to, true)) {
                throw new TransportException('down');
            }

            array_push($this->delivered, ...$to);
        }

        public function __toString(): string
        {
            return 'failing';
        }
    };
    Mail::swap(new MailManager(app()));
    Mail::extend('failing', fn (): AbstractTransport => $transport);
    config()->set('mail.mailers.failing', ['transport' => 'failing']);
    config()->set('mail.default', 'failing');
    $delivery = deliveryOf($schedule);

    expect(fn () => app(DeliverDeck::class)->handle($delivery))
        ->toThrow(fn (DeliveryFailed $exception) => expect($exception->retryable)->toBeTrue()->and($exception->getMessage())->toContain('O e-mail da plataforma'));
    expect($transport->delivered)->toBe([$ana->email])
        ->and($delivery->refresh()->sent_to)->toBe([$ana->id])
        ->and($delivery->status)->toBe(DeckDeliveryStatus::Pending);
});
