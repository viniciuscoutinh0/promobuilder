<?php

declare(strict_types=1);

namespace App\Actions\Apps\Emails;

use App\Enums\AppEnvironment;
use App\Mail\AppEmailProviderFailing;
use App\Mail\AppEmailsFailing;
use App\Models\EmailSend;
use App\Models\MailSettings;
use App\Models\User;
use App\Queries\Emails\EmailSendsQuery;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Warns about an app email that failed: the project's owner at most once an hour, and the admins when
 * failures in several projects at once point at the provider (ADR 0012). Preview failures stay in the log only.
 */
final readonly class NotifyEmailFailures
{
    private const int NOTICE_EVERY_MINUTES = 60;

    /** The owner's notice waits this long, so a burst of failures goes out as one summary. */
    private const int OWNER_SUMMARY_DELAY_MINUTES = 10;

    private const int PROVIDER_WINDOW_MINUTES = 10;

    private const int PROVIDER_FAILURES = 5;

    private const int PROVIDER_PROJECTS = 3;

    public function __construct(private EmailSendsQuery $sends) {}

    public function handle(EmailSend $send): void
    {
        if ($send->environment === AppEnvironment::Preview) {
            return;
        }

        $this->warnOwner($send);
        $this->warnAdmins($send);
    }

    private function warnOwner(EmailSend $send): void
    {
        $project = $send->project;
        if ($project === null || ! Cache::add("app-emails:failing:{$project->id}", true, now()->addMinutes(self::NOTICE_EVERY_MINUTES))) {
            return;
        }

        Mail::to($project->owner)->queue(
            (new AppEmailsFailing($project, $send->updated_at->toImmutable()))->delay(now()->addMinutes(self::OWNER_SUMMARY_DELAY_MINUTES)),
        );
    }

    private function warnAdmins(EmailSend $send): void
    {
        $recent = $this->sends->failuresAcrossProjects(now()->subMinutes(self::PROVIDER_WINDOW_MINUTES));
        if ($recent['failures'] < self::PROVIDER_FAILURES || $recent['projects'] < self::PROVIDER_PROJECTS) {
            return;
        }

        $admins = User::query()->where('is_admin', true)->get();
        if ($admins->isEmpty() || ! Cache::add('app-emails:provider-failing', true, now()->addMinutes(self::NOTICE_EVERY_MINUTES))) {
            return;
        }

        Mail::to($admins)->queue(new AppEmailProviderFailing(
            $recent['failures'],
            $recent['projects'],
            self::PROVIDER_WINDOW_MINUTES,
            MailSettings::current()->provider?->name,
            Str::limit((string) $send->error, 300),
        ));
    }
}
