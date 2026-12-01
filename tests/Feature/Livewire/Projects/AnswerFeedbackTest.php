<?php

declare(strict_types=1);

use App\Enums\FeedbackRating;
use App\Enums\FeedbackReason;
use App\Livewire\Projects\Show;
use App\Models\Message;
use App\Models\MessageFeedback;
use App\Models\Project;
use App\Models\ProjectMember;
use Livewire\Livewire;

it('rates an answer up and removes the vote on a second click', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->create();

    $component = Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->assertSeeHtml('rate('.$answer->id.', \'up\')')
        ->call('rate', $answer->id, 'up');

    expect(MessageFeedback::query()->sole()->rating)->toBe(FeedbackRating::Up);

    $component->call('rate', $answer->id, 'up');

    expect(MessageFeedback::query()->count())->toBe(0);
});

it('asks why after a thumbs down and stores the reason and comment', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->call('rate', $answer->id, 'down')
        ->assertSet('feedbackMessageId', $answer->id)
        ->set('feedback.reason', 'not_working')
        ->set('feedback.comment', 'O botão não salva.')
        ->call('saveFeedback')
        ->assertHasNoErrors()
        ->assertSet('feedbackMessageId', null);

    $feedback = MessageFeedback::query()->sole();
    expect($feedback->rating)->toBe(FeedbackRating::Down)
        ->and($feedback->reason)->toBe(FeedbackReason::NotWorking)
        ->and($feedback->comment)->toBe('O botão não salva.');
});

it('validates the reason and the size of the comment', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->call('rate', $answer->id, 'down')
        ->set('feedback.reason', 'nonsense')
        ->set('feedback.comment', str_repeat('a', 1001))
        ->call('saveFeedback')
        ->assertHasErrors(['feedback.reason', 'feedback.comment']);
});

it('does not let viewers rate answers', function (): void {
    $project = Project::factory()->create();
    $answer = Message::factory()->for($project)->assistant()->create();
    $viewer = ProjectMember::factory()->viewer()->for($project)->create()->user;

    Livewire::actingAs($viewer)->test(Show::class, ['project' => $project])
        ->assertDontSeeHtml('rate('.$answer->id)
        ->call('rate', $answer->id, 'up');

    expect(MessageFeedback::query()->count())->toBe(0);
});

it('ignores answers of other projects', function (): void {
    $project = Project::factory()->create();
    $foreign = Message::factory()->assistant()->create();

    Livewire::actingAs($project->owner)->test(Show::class, ['project' => $project])
        ->call('rate', $foreign->id, 'up');

    expect(MessageFeedback::query()->count())->toBe(0);
});
