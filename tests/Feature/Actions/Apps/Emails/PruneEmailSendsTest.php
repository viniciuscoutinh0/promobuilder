<?php

declare(strict_types=1);

use App\Actions\Apps\Emails\PruneEmailSends;
use App\Models\EmailSend;
use Illuminate\Support\Facades\Storage;

it('deletes log entries past the retention and attachments their job left behind', function (): void {
    Storage::fake('local');
    $this->travelTo('2026-09-01 10:00:00');
    $old = EmailSend::factory()->sent()->create();
    Storage::disk('local')->put('email-attachments/lost/0', 'pdf');
    touch(Storage::disk('local')->path('email-attachments/lost/0'), now()->getTimestamp());
    $this->travelTo('2026-12-01 09:00:00');
    $recent = EmailSend::factory()->create();
    Storage::disk('local')->put("email-attachments/{$recent->id}/0", 'pdf');
    touch(Storage::disk('local')->path("email-attachments/{$recent->id}/0"), now()->getTimestamp());
    $this->travelTo('2026-12-01 10:00:00');

    expect(app(PruneEmailSends::class)->handle())->toBe(1)
        ->and(EmailSend::query()->pluck('id')->all())->toBe([$recent->id])
        ->and(EmailSend::query()->find($old->id))->toBeNull()
        ->and(Storage::disk('local')->directories('email-attachments'))->toBe(["email-attachments/{$recent->id}"]);
});
