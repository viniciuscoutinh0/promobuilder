<?php

declare(strict_types=1);

use App\Models\EmailSend;

it('prunes the email log past its retention', function (): void {
    $this->travelTo('2026-09-01 10:00:00');
    EmailSend::factory()->sent()->create();
    $this->travelTo('2026-12-01 10:00:00');
    $recent = EmailSend::factory()->create();

    $this->artisan('promobuilder:prune-email-sends')->expectsOutputToContain('Deleted 1 old email log entries.')->assertSuccessful();

    expect(EmailSend::query()->pluck('id')->all())->toBe([$recent->id]);
});
