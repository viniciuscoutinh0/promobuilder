<?php

declare(strict_types=1);

use App\Enums\FeedbackReason;
use App\Livewire\Admin\Feedback;
use App\Models\MessageFeedback;
use App\Models\User;
use Livewire\Livewire;

it('lists the thumbs down with the project, reason and comment', function (): void {
    $feedback = MessageFeedback::factory()->down(FeedbackReason::NotWorking)->create(['comment' => 'Tela branca no celular']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Feedback::class)
        ->assertSee($feedback->message->project->name)
        ->assertSee('Não funcionou')
        ->assertSee('Tela branca no celular')
        ->assertSeeHtml(route('projects.show', $feedback->message->project));
});

it('filters by reason', function (): void {
    MessageFeedback::factory()->down(FeedbackReason::NotWorking)->create(['comment' => 'quebrou']);
    MessageFeedback::factory()->down(FeedbackReason::BadVisual)->create(['comment' => 'feio']);

    Livewire::actingAs(User::factory()->admin()->create())->test(Feedback::class)
        ->set('filters.reason', 'bad_visual')
        ->assertSee('feio')
        ->assertDontSee('quebrou');
});

it('titles the table with the active filters and the count', function (): void {
    MessageFeedback::factory()->down(FeedbackReason::BadVisual)->create();

    Livewire::actingAs(User::factory()->admin()->create())->test(Feedback::class)
        ->assertSee(['Todos os motivos', '1 resposta · Últimos 30 dias'])
        ->set('filters.reason', 'bad_visual')
        ->set('filters.days', '')
        ->assertSee(['Visual ruim', '1 resposta · Todo o período']);
});

it('is only for admins', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.feedback'))
        ->assertForbidden();
});
