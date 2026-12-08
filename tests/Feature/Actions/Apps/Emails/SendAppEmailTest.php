<?php

declare(strict_types=1);

use App\Actions\Apps\Emails\SendAppEmail;
use App\Data\Apps\AppContextData;
use App\Data\Apps\AppManifestData;
use App\Data\Emails\AppEmailRequestData;
use App\Enums\AppEnvironment;
use App\Enums\EmailSendStatus;
use App\Exceptions\Apps\AppEmailLimitReached;
use App\Exceptions\Apps\AppEmailNotFound;
use App\Exceptions\Apps\AppEmailsUnavailable;
use App\Exceptions\Emails\InvalidEmailVariables;
use App\Jobs\SendAppEmailJob;
use App\Models\EmailSend;
use App\Models\MailProvider;
use App\Models\MailSettings;
use App\Models\Project;
use App\Models\Version;
use Illuminate\Support\Facades\Queue;

/**
 * A project with emails on, a provider in use and a version holding the "aviso" template.
 *
 * @return array{0: Project, 1: Version}
 */
function emailingProject(): array
{
    MailSettings::current()->update(['mail_provider_id' => MailProvider::factory()->tested()->create()->id]);
    $project = Project::factory()->create(['name' => 'Trocas', 'emails_enabled_at' => now()]);
    $version = Version::factory()->for($project)->create(['email_templates' => [
        'aviso' => ['subject' => 'Troca {{numero}}', 'variables' => ['numero' => 'number'], 'html' => '<p>Troca {{numero}} registrada.</p>'],
    ]]);

    return [$project, $version];
}

function emailContext(Project $project, ?Version $version, AppEnvironment $environment = AppEnvironment::Production): AppContextData
{
    return new AppContextData($project, $project->owner, $environment, AppManifestData::fromArray(null), $version?->id);
}

function avisoTo(array $to = ['ana@promofarma.com.br'], array $vars = ['numero' => 7]): AppEmailRequestData
{
    return new AppEmailRequestData(template: 'aviso', to: $to, cc: ['gerente@promofarma.com.br'], vars: $vars);
}

it('records the send without its body and queues it rendered from the served version', function (): void {
    Queue::fake([SendAppEmailJob::class]);
    [$project, $version] = emailingProject();

    $send = app(SendAppEmail::class)->handle(emailContext($project, $version), avisoTo());

    expect($send->refresh())
        ->status->toBe(EmailSendStatus::Queued)
        ->template->toBe('aviso')
        ->version_id->toBe($version->id)
        ->user_id->toBe($project->owner->id)
        ->recipients->toBe(['to' => ['ana@promofarma.com.br'], 'cc' => ['gerente@promofarma.com.br'], 'bcc' => []])
        ->and(json_encode($send->getAttributes()))->not->toContain('registrada');

    Queue::assertPushed(SendAppEmailJob::class, fn (SendAppEmailJob $job): bool => $job->sendId === $send->id
        && $job->email->subject === 'Troca 7'
        && str_contains($job->email->html, '<p>Troca 7 registrada.</p>')
        && str_contains($job->email->html, 'Enviado pelo app Trocas via PromoBuilder'));
});

it('marks a preview email and says where it would have gone', function (): void {
    Queue::fake([SendAppEmailJob::class]);
    [$project, $version] = emailingProject();

    app(SendAppEmail::class)->handle(emailContext($project, $version, AppEnvironment::Preview), avisoTo());

    Queue::assertPushed(SendAppEmailJob::class, fn (SendAppEmailJob $job): bool => $job->email->subject === '[preview] Troca 7'
        && str_contains($job->email->html, 'Para: ana@promofarma.com.br · Cc: gerente@promofarma.com.br')
        && str_contains($job->email->text, 'enviado só para você'));
});

it('refuses while the emails are off or no provider is in use', function (): void {
    Queue::fake([SendAppEmailJob::class]);
    [$project, $version] = emailingProject();

    $project->update(['emails_enabled_at' => null]);
    expect(fn () => app(SendAppEmail::class)->handle(emailContext($project, $version), avisoTo()))->toThrow(AppEmailsUnavailable::class, 'turns them on');

    $project->update(['emails_enabled_at' => now()]);
    MailSettings::current()->update(['mail_provider_id' => null]);
    expect(fn () => app(SendAppEmail::class)->handle(emailContext($project, $version), avisoTo()))->toThrow(AppEmailsUnavailable::class, 'not configured');

    Queue::assertNothingPushed();
});

it('refuses a template the served version does not have, or wrong variables', function (): void {
    Queue::fake([SendAppEmailJob::class]);
    [$project, $version] = emailingProject();

    expect(fn () => app(SendAppEmail::class)->handle(emailContext($project, null), avisoTo()))->toThrow(AppEmailNotFound::class)
        ->and(fn () => app(SendAppEmail::class)->handle(emailContext($project, $version), new AppEmailRequestData('outro', ['ana@promofarma.com.br'])))->toThrow(AppEmailNotFound::class)
        ->and(fn () => app(SendAppEmail::class)->handle(emailContext($project, $version), avisoTo(vars: ['numero' => 'sete'])))->toThrow(InvalidEmailVariables::class);

    expect(EmailSend::query()->count())->toBe(0);
});

it('stops at the daily limit of the project', function (): void {
    Queue::fake([SendAppEmailJob::class]);
    [$project, $version] = emailingProject();
    MailSettings::current()->update(['daily_limit' => 2]);
    EmailSend::factory()->for($project)->create(['created_at' => now()->subDay()]);
    EmailSend::factory()->for($project)->create();

    app(SendAppEmail::class)->handle(emailContext($project, $version), avisoTo());

    expect(fn () => app(SendAppEmail::class)->handle(emailContext($project, $version), avisoTo()))->toThrow(AppEmailLimitReached::class, 'limit of 2 emails today');
});

it('stops at the per-minute limit of each person', function (): void {
    Queue::fake([SendAppEmailJob::class]);
    [$project, $version] = emailingProject();
    MailSettings::current()->update(['per_minute_limit' => 2]);

    app(SendAppEmail::class)->handle(emailContext($project, $version), avisoTo());
    app(SendAppEmail::class)->handle(emailContext($project, $version), avisoTo());

    expect(fn () => app(SendAppEmail::class)->handle(emailContext($project, $version), avisoTo()))->toThrow(AppEmailLimitReached::class, 'per minute');

    $this->travel(61)->seconds();
    app(SendAppEmail::class)->handle(emailContext($project, $version), avisoTo());
    expect(EmailSend::query()->count())->toBe(3);
});
