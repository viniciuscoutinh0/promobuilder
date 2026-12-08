<?php

declare(strict_types=1);

namespace App\Actions\Apps\Emails;

use App\Data\Apps\AppContextData;
use App\Data\Emails\AppEmailRequestData;
use App\Data\Emails\EmailAttachmentData;
use App\Enums\AppEnvironment;
use App\Enums\EmailSendStatus;
use App\Exceptions\Apps\AppEmailLimitReached;
use App\Exceptions\Apps\AppEmailNotFound;
use App\Exceptions\Apps\AppEmailsUnavailable;
use App\Exceptions\Emails\InvalidEmailVariables;
use App\Jobs\SendAppEmailJob;
use App\Models\EmailSend;
use App\Models\MailSettings;
use App\Models\Version;
use App\Queries\Emails\EmailSendsQuery;
use App\Services\Emails\EmailAttachments;
use App\Services\Emails\EmailTemplateRenderer;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Accepts an app's email: checks it, renders it from the template the served version froze and
 * queues it. The app gets the send back at once (ADR 0012).
 */
final readonly class SendAppEmail
{
    public function __construct(
        private EmailTemplateRenderer $renderer,
        private EmailAttachments $attachments,
        private EmailSendsQuery $sends,
    ) {}

    /**
     * @throws AppEmailsUnavailable|AppEmailNotFound|AppEmailLimitReached|InvalidEmailVariables
     */
    public function handle(AppContextData $context, AppEmailRequestData $data): EmailSend
    {
        $project = $context->project;
        $settings = MailSettings::current();

        if (! $project->emailsEnabled()) {
            throw AppEmailsUnavailable::disabled();
        }

        if ($settings->mail_provider_id === null) {
            throw AppEmailsUnavailable::notConfigured();
        }

        $version = $context->versionId === null ? null : Version::query()->find($context->versionId, ['id', 'email_templates']);
        $template = $version?->emailTemplate($data->template) ?? throw AppEmailNotFound::template($data->template);

        $preview = $context->environment === AppEnvironment::Preview;
        $email = $this->renderer->render($template, $data->vars, $project->name, $preview ? $this->previewNotice($data) : null);

        $this->checkLimits($context, $settings);

        $send = EmailSend::query()->create([
            'project_id' => $project->id,
            'environment' => $context->environment,
            'version_id' => $version->id,
            'user_id' => $context->user->id,
            'template' => $template->name,
            'recipients' => $data->recipients(),
            'reply_to' => $data->replyTo,
            'status' => EmailSendStatus::Queued,
        ]);

        $files = $this->attachments->store($send->id, $data->attachments);
        if ($files !== []) {
            $send->update(['attachments' => array_map(fn (EmailAttachmentData $file): array => ['filename' => $file->filename, 'size' => $file->size], $files)]);
        }

        SendAppEmailJob::dispatch(
            $send->id,
            $preview ? "[preview] {$email->subject}" : $email->subject,
            $email->html,
            $email->text,
            array_map(fn (EmailAttachmentData $file): array => $file->toArray(), $files),
        )->afterCommit();

        return $send;
    }

    private function checkLimits(AppContextData $context, MailSettings $settings): void
    {
        if ($this->sends->countToday($context->project->id) >= $settings->daily_limit) {
            throw AppEmailLimitReached::daily($settings->daily_limit);
        }

        $key = "app-email:{$context->project->id}:{$context->environment->value}:{$context->user->id}";
        if (RateLimiter::tooManyAttempts($key, $settings->per_minute_limit)) {
            throw AppEmailLimitReached::perMinute($settings->per_minute_limit);
        }

        RateLimiter::hit($key);
    }

    /**
     * The preview sends only to whoever tests: the email says who it would have gone to.
     */
    private function previewNotice(AppEmailRequestData $data): string
    {
        $lines = array_filter([
            'Para: '.implode(', ', $data->to),
            $data->cc === [] ? null : 'Cc: '.implode(', ', $data->cc),
            $data->bcc === [] ? null : 'Cco: '.implode(', ', $data->bcc),
        ]);

        return 'E-mail de teste do preview, enviado só para você. No app publicado ele iria para — '.implode(' · ', $lines);
    }
}
