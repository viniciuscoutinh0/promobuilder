<?php

declare(strict_types=1);

use App\Enums\FeedbackRating;
use App\Enums\FeedbackReason;
use App\Models\Message;
use App\Models\MessageFeedback;
use App\Models\Project;
use App\Queries\Feedback\RecentDownvotesQuery;

it('returns the latest thumbs down of the project with the prompt each answer replied to', function (): void {
    $project = Project::factory()->create();
    Message::factory()->for($project)->create(['content' => 'Crie a tela de pedidos']);
    $answer = Message::factory()->for($project)->assistant()->create();
    MessageFeedback::factory()->down(FeedbackReason::NotWhatIAsked)->for($answer)->create(['comment' => 'Pedi uma tabela, veio um card.']);
    MessageFeedback::factory()->for(Message::factory()->for($project)->assistant())->create(['rating' => FeedbackRating::Up]);
    MessageFeedback::factory()->down()->create();

    $downvotes = app(RecentDownvotesQuery::class)->handle($project);

    expect($downvotes)->toHaveCount(1)
        ->and($downvotes[0]->reason)->toBe(FeedbackReason::NotWhatIAsked)
        ->and($downvotes[0]->comment)->toBe('Pedi uma tabela, veio um card.')
        ->and($downvotes[0]->prompt)->toBe('Crie a tela de pedidos');
});

it('keeps only the five newest', function (): void {
    $project = Project::factory()->create();
    $feedback = collect(range(1, 6))->map(fn (int $day) => MessageFeedback::factory()->down()
        ->for(Message::factory()->for($project)->assistant())
        ->create(['comment' => "voto {$day}", 'created_at' => now()->subDays(10 - $day)]));

    $downvotes = app(RecentDownvotesQuery::class)->handle($project);

    expect(array_map(fn ($downvote) => $downvote->comment, $downvotes))
        ->toBe(['voto 6', 'voto 5', 'voto 4', 'voto 3', 'voto 2']);
});
