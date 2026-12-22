<?php

declare(strict_types=1);

use App\Mail\AppEmailsFailing;
use App\Models\Project;
use Illuminate\Support\Facades\Mail;

it('goes out for a live project and not for one deleted while the mail waited', function (): void {
    $project = Project::factory()->create();
    $mail = fn (): AppEmailsFailing => (new AppEmailsFailing($project, now()->toImmutable()))->to('ana@promofarma.com.br');

    $mail()->send(Mail::mailer());
    $project->delete();
    $mail()->send(Mail::mailer());

    expect(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);
});
