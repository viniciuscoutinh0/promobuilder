<?php

declare(strict_types=1);

use App\Actions\Chat\BuildFromSpec;
use App\Enums\MessageRole;
use App\Enums\SpecDraftState;
use App\Exceptions\Chat\DailyQuotaExceeded;
use App\Jobs\GenerateChangeJob;
use App\Models\Message;
use App\Models\Project;
use App\Models\TokenUsage;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

it('leaves the draft pending when the quota is spent, so nothing is approved without a build', function (): void {
    Queue::fake([GenerateChangeJob::class]);
    $user = User::factory()->create(['daily_token_limit' => 1000]);
    $project = Project::factory()->for($user, 'owner')->create();
    TokenUsage::factory()->for($user)->create(['input_tokens' => 800, 'output_tokens' => 200]);
    $draft = Message::factory()->for($project)->assistant()->create(['plan_mode' => true, 'spec_state' => SpecDraftState::Pending, 'spec_draft' => '# Spec']);

    expect(fn () => app(BuildFromSpec::class)->handle($project, $user, $draft))->toThrow(DailyQuotaExceeded::class)
        ->and($draft->refresh()->spec_state)->toBe(SpecDraftState::Pending)
        ->and($project->versions()->count())->toBe(0)
        ->and($project->messages()->where('role', MessageRole::User->value)->exists())->toBeFalse();
});
