<?php

declare(strict_types=1);

use App\Enums\EmailSendStatus;
use App\Models\EmailSend;
use App\Models\Project;
use App\Queries\Emails\EmailSendsQuery;

it('lists the log newest first, by project and by status', function (): void {
    $project = Project::factory()->create();
    $this->travelTo('2026-12-01 10:00:00');
    $old = EmailSend::factory()->for($project)->sent()->create();
    $this->travelTo('2026-12-02 10:00:00');
    $failed = EmailSend::factory()->for($project)->failed()->create();
    $elsewhere = EmailSend::factory()->sent()->create();

    $query = app(EmailSendsQuery::class);

    expect($query->handle(null, null, 15, 'page')->pluck('id')->all())->toBe([$elsewhere->id, $failed->id, $old->id])
        ->and($query->handle($project->id, null, 15, 'page')->pluck('id')->all())->toBe([$failed->id, $old->id])
        ->and($query->handle($project->id, EmailSendStatus::Sent, 15, 'page')->pluck('id')->all())->toBe([$old->id]);
});

it('counts the emails a project had accepted today', function (): void {
    $project = Project::factory()->create();
    $this->travelTo('2026-12-01 23:00:00');
    EmailSend::factory()->for($project)->create();
    $this->travelTo('2026-12-02 08:00:00');
    EmailSend::factory()->for($project)->failed()->create();
    EmailSend::factory()->create();

    expect(app(EmailSendsQuery::class)->countToday($project->id))->toBe(1);
});

it('counts the day in São Paulo, not in UTC', function (): void {
    $project = Project::factory()->create();
    $this->travelTo('2026-12-01 23:00:00'); // 20:00 in São Paulo
    EmailSend::factory()->for($project)->create();
    $this->travelTo('2026-12-02 01:00:00'); // 22:00 in São Paulo, the same day

    expect(app(EmailSendsQuery::class)->countToday($project->id))->toBe(1);
});
