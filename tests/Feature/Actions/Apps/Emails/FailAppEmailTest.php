<?php

declare(strict_types=1);

use App\Actions\Apps\Emails\FailAppEmail;
use App\Enums\EmailSendStatus;
use App\Models\EmailSend;

it('records the last error of an email whose retries ran out', function (): void {
    $send = EmailSend::factory()->create();

    app(FailAppEmail::class)->handle($send->id, new RuntimeException('Connection refused'));

    expect($send->refresh())->status->toBe(EmailSendStatus::Failed)->error->toBe('Connection refused');
});

it('leaves an email already sent as it is', function (): void {
    $send = EmailSend::factory()->sent()->create();

    app(FailAppEmail::class)->handle($send->id, new RuntimeException('late'));

    expect($send->refresh()->status)->toBe(EmailSendStatus::Sent);
});
