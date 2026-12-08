<?php

declare(strict_types=1);

use App\Actions\Apps\Emails\DeliverAppEmail;
use App\Data\Emails\RenderedEmailData;
use App\Enums\EmailSendStatus;
use App\Jobs\SendAppEmailJob;
use App\Models\EmailSend;
use App\Models\MailProvider;
use App\Models\MailSettings;
use App\Models\Project;

it('delivers the email it carries, and marks it failed when the retries run out', function (): void {
    $sent = fakeProviderMailer();
    MailSettings::current()->update(['mail_provider_id' => MailProvider::factory()->tested()->create()->id]);
    $send = EmailSend::factory()->for(Project::factory()->create(['emails_enabled_at' => now()]))->create();
    $job = new SendAppEmailJob($send->id, new RenderedEmailData('Assunto', '<p>Oi</p>', 'Oi'));

    $job->handle(app(DeliverAppEmail::class));
    expect($sent->messages())->toHaveCount(1);

    $other = EmailSend::factory()->create();
    (new SendAppEmailJob($other->id, new RenderedEmailData('A', 'B', 'C')))->failed(new RuntimeException('Timeout'));
    expect($other->refresh())->status->toBe(EmailSendStatus::Failed)->error->toBe('Timeout');
});
