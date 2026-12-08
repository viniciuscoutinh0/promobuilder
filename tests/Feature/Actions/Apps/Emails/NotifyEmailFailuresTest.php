<?php

declare(strict_types=1);

use App\Actions\Apps\Emails\FailAppEmail;
use App\Mail\AppEmailProviderFailing;
use App\Mail\AppEmailsFailing;
use App\Models\EmailSend;
use App\Models\MailProvider;
use App\Models\MailSettings;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

function failEmail(EmailSend $send, string $error = 'Connection refused'): void
{
    app(FailAppEmail::class)->handle($send->id, new RuntimeException($error));
}

it('warns the owner once for a burst of failures, summing them up when the notice goes out', function (): void {
    Mail::fake();
    $project = Project::factory()->create(['name' => 'Trocas']);
    $this->travelTo('2026-12-07 10:00:00');
    failEmail(EmailSend::factory()->for($project)->create(['template' => 'troca-aprovada']));
    $this->travelTo('2026-12-07 10:04:00');
    failEmail(EmailSend::factory()->for($project)->create(['template' => 'troca-negada']));
    $this->travelTo('2026-12-07 10:08:00');
    failEmail(EmailSend::factory()->for($project)->create(['template' => 'troca-aprovada']), '550 mailbox unavailable');

    Mail::assertQueuedCount(1);
    Mail::assertQueued(AppEmailsFailing::class, fn (AppEmailsFailing $mail): bool => $mail->hasTo($project->owner->email)
        && $mail->delay->eq(now()->setTime(10, 10)));

    $this->travelTo('2026-12-07 10:10:00');
    $mail = Mail::queued(AppEmailsFailing::class)->sole();
    $mail->assertHasSubject('E-mails do app "Trocas" não saíram')
        ->assertSeeInHtml('3 e-mails do app não saíram')
        ->assertSeeInHtml('troca-aprovada, troca-negada')
        ->assertSeeInText('Último erro: 550 mailbox unavailable')
        ->assertSeeInText('tab=mais&section=emails');
});

it('warns the owner again only after an hour', function (): void {
    Mail::fake();
    $project = Project::factory()->create();
    $this->travelTo('2026-12-07 10:00:00');
    failEmail(EmailSend::factory()->for($project)->create());
    $this->travelTo('2026-12-07 10:59:00');
    failEmail(EmailSend::factory()->for($project)->create());
    $this->travelTo('2026-12-07 11:01:00');
    failEmail(EmailSend::factory()->for($project)->create());

    Mail::assertQueuedCount(2);
});

it('keeps preview failures in the log without a notice', function (): void {
    Mail::fake();

    failEmail(EmailSend::factory()->preview()->create());

    Mail::assertNothingQueued();
});

it('warns the admins once when failures in several projects point at the provider', function (): void {
    Mail::fake();
    MailSettings::current()->update(['mail_provider_id' => MailProvider::factory()->create(['name' => 'Resend'])->id]);
    $admin = User::factory()->admin()->create();
    $projects = Project::factory()->count(3)->create();

    foreach ([0, 1, 2, 0, 1] as $index) {
        failEmail(EmailSend::factory()->for($projects[$index])->create(), 'Authentication failed');
    }
    failEmail(EmailSend::factory()->for($projects[2])->create());

    Mail::assertQueued(AppEmailsFailing::class, 3);
    Mail::assertQueued(AppEmailProviderFailing::class, 1);
    Mail::queued(AppEmailProviderFailing::class)->sole()
        ->assertHasTo($admin->email)
        ->assertSeeInText('5 e-mails falharam em 3 projetos nos últimos 10 minutos.')
        ->assertSeeInText('Provedor em uso: Resend')
        ->assertSeeInText('Último erro: Authentication failed');
});

it('leaves the admins alone while the failures stay in one or two projects', function (): void {
    Mail::fake();
    User::factory()->admin()->create();
    $projects = Project::factory()->count(2)->create();

    foreach ([0, 1, 0, 1, 0, 1] as $index) {
        failEmail(EmailSend::factory()->for($projects[$index])->create());
    }

    Mail::assertNotQueued(AppEmailProviderFailing::class);
});

it('sends the notice through the platform mailer, not the apps provider that is failing', function (): void {
    fakeProviderMailer(new RuntimeException('provider down'));
    $project = Project::factory()->create();

    failEmail(EmailSend::factory()->for($project)->create());

    $messages = app('mailer')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1)
        ->and($messages->first()->getOriginalMessage()->getTo()[0]->getAddress())->toBe($project->owner->email);
});
