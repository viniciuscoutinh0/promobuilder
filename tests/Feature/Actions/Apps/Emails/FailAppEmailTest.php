<?php

declare(strict_types=1);

use App\Actions\Apps\Emails\FailAppEmail;
use App\Enums\EmailSendStatus;
use App\Models\EmailSend;
use App\Services\Emails\EmailAttachments;
use Illuminate\Support\Facades\Storage;

it('records the last error of an email whose retries ran out and deletes its files', function (): void {
    Storage::fake('local');
    $send = EmailSend::factory()->create();
    app(EmailAttachments::class)->store($send->id, [['filename' => 'a.csv', 'contents' => 'a,b']]);

    app(FailAppEmail::class)->handle($send->id, new RuntimeException('Connection refused'));

    expect($send->refresh())->status->toBe(EmailSendStatus::Failed)->error->toBe('Connection refused')
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('leaves an email already sent as it is', function (): void {
    $send = EmailSend::factory()->sent()->create();

    app(FailAppEmail::class)->handle($send->id, new RuntimeException('late'));

    expect($send->refresh()->status)->toBe(EmailSendStatus::Sent);
});
