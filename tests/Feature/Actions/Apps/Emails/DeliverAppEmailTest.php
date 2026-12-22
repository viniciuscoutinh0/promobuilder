<?php

declare(strict_types=1);

use App\Actions\Apps\Emails\DeliverAppEmail;
use App\Data\Emails\RenderedEmailData;
use App\Enums\EmailSendStatus;
use App\Exceptions\Mail\MailProviderFailed;
use App\Models\EmailSend;
use App\Models\MailProvider;
use App\Models\MailSettings;
use App\Models\Project;
use App\Models\User;
use App\Services\Emails\EmailAttachments;
use Illuminate\Support\Facades\Storage;

function queuedEmail(array $attributes = []): EmailSend
{
    MailSettings::current()->update(['mail_provider_id' => MailProvider::factory()->tested()->create(['from_address' => 'apps@promofarma.com.br'])->id]);

    return EmailSend::factory()
        ->for(Project::factory()->create(['name' => 'Trocas', 'emails_enabled_at' => now()]))
        ->create(['recipients' => ['to' => ['ana@promofarma.com.br'], 'cc' => ['bia@promofarma.com.br'], 'bcc' => ['chefe@promofarma.com.br']], 'reply_to' => 'loja@promofarma.com.br', ...$attributes]);
}

function renderedEmail(): RenderedEmailData
{
    return new RenderedEmailData('Troca 7', '<p>Troca 7</p>', 'Troca 7');
}

it('sends to the recipients from the provider with the app name, and records it sent', function (): void {
    $sent = fakeProviderMailer();
    $send = queuedEmail();

    app(DeliverAppEmail::class)->handle($send->id, renderedEmail());

    $message = $sent->messages()->sole()->getOriginalMessage();
    expect($message->getFrom()[0]->toString())->toBe('"Trocas" <apps@promofarma.com.br>')
        ->and(array_map(fn ($address) => $address->getAddress(), $message->getTo()))->toBe(['ana@promofarma.com.br'])
        ->and($message->getCc()[0]->getAddress())->toBe('bia@promofarma.com.br')
        ->and($message->getBcc()[0]->getAddress())->toBe('chefe@promofarma.com.br')
        ->and($message->getReplyTo()[0]->getAddress())->toBe('loja@promofarma.com.br')
        ->and($message->getSubject())->toBe('Troca 7')
        ->and($message->getHtmlBody())->toBe('<p>Troca 7</p>')
        ->and($message->getTextBody())->toBe('Troca 7')
        ->and($send->refresh())->status->toBe(EmailSendStatus::Sent)->sent_at->not->toBeNull();
});

it('sends a preview email only to the person who tested it', function (): void {
    $sent = fakeProviderMailer();
    $tester = User::factory()->create(['email' => 'teste@promofarma.com.br']);
    $send = queuedEmail(['environment' => 'preview', 'user_id' => $tester->id]);

    app(DeliverAppEmail::class)->handle($send->id, renderedEmail());

    $message = $sent->messages()->sole()->getOriginalMessage();
    expect(array_map(fn ($address) => $address->getAddress(), $message->getTo()))->toBe(['teste@promofarma.com.br'])
        ->and($message->getCc())->toBe([])
        ->and($message->getBcc())->toBe([])
        ->and($message->getReplyTo())->toBe([]);
});

it('cancels instead of sending when the email is no longer allowed', function (Closure $change, string $reason): void {
    $sent = fakeProviderMailer();
    $send = queuedEmail();
    $change($send);

    app(DeliverAppEmail::class)->handle($send->id, renderedEmail());

    expect($sent->messages())->toHaveCount(0)
        ->and($send->refresh())->status->toBe(EmailSendStatus::Canceled)->error->toContain($reason);
})->with([
    'emails turned off' => [fn (EmailSend $send) => $send->project->update(['emails_enabled_at' => null]), 'turned the emails off'],
    'project deleted' => [fn (EmailSend $send) => $send->project->delete(), 'project was deleted'],
    'no provider' => [fn () => MailSettings::current()->update(['mail_provider_id' => null]), 'No mail provider'],
    'domain removed' => [fn () => config()->set('promobuilder.invite_domains', ['outra.com.br']), 'no longer in the allowed domains'],
    'reply-to domain removed' => [function (EmailSend $send): void {
        MailSettings::current()->update(['extra_domains' => ['fornecedor.com']]);
        $send->update(['reply_to' => 'joao@fornecedor.com']);
        MailSettings::current()->update(['extra_domains' => []]);
    }, 'no longer in the allowed domains'],
]);

it('sends once even when the job runs twice', function (): void {
    $sent = fakeProviderMailer();
    $send = queuedEmail();

    app(DeliverAppEmail::class)->handle($send->id, renderedEmail());
    app(DeliverAppEmail::class)->handle($send->id, renderedEmail());

    expect($sent->messages())->toHaveCount(1);
});

it('never sends again an email an earlier run was sending when it died', function (): void {
    $sent = fakeProviderMailer();
    $send = queuedEmail(['status' => EmailSendStatus::Sending]);

    app(DeliverAppEmail::class)->handle($send->id, renderedEmail());

    expect($sent->messages())->toHaveCount(0)
        ->and($send->refresh())->status->toBe(EmailSendStatus::Failed)->error->toContain('may have gone out');
});

it('lets the job retry when the provider fails', function (): void {
    fakeProviderMailer(new RuntimeException('Connection refused'));
    $send = queuedEmail();

    expect(fn () => app(DeliverAppEmail::class)->handle($send->id, renderedEmail()))->toThrow(MailProviderFailed::class);

    expect($send->refresh()->status)->toBe(EmailSendStatus::Queued);
});

it('attaches the files kept for the send and deletes them once sent or canceled', function (): void {
    Storage::fake('local');
    $sent = fakeProviderMailer();
    $send = queuedEmail();
    $send->update(['attachments' => app(EmailAttachments::class)->store($send->id, [['filename' => 'nota.pdf', 'contents' => '%PDF-1.4']])]);

    app(DeliverAppEmail::class)->handle($send->id, renderedEmail());

    $attachment = $sent->messages()->sole()->getOriginalMessage()->getAttachments()[0];
    expect($attachment->getFilename())->toBe('nota.pdf')
        ->and($attachment->getBody())->toBe('%PDF-1.4')
        ->and($attachment->getContentType())->toBe('application/pdf')
        ->and(Storage::disk('local')->allFiles())->toBe([]);

    $canceled = queuedEmail();
    $canceled->project->update(['emails_enabled_at' => null]);
    $canceled->update(['attachments' => app(EmailAttachments::class)->store($canceled->id, [['filename' => 'nota.pdf', 'contents' => '%PDF-1.4']])]);
    app(DeliverAppEmail::class)->handle($canceled->id, renderedEmail());
    expect(Storage::disk('local')->allFiles())->toBe([]);
});
