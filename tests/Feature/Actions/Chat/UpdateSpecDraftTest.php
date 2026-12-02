<?php

declare(strict_types=1);

use App\Actions\Chat\UpdateSpecDraft;
use App\Enums\MessageStatus;
use App\Enums\SpecDraftState;
use App\Exceptions\Chat\GenerationInProgress;
use App\Models\Message;

it('changes only the text of a pending draft', function (): void {
    $pending = Message::factory()->assistant()->create(['spec_state' => SpecDraftState::Pending, 'spec_draft' => '# Spec']);
    $approved = Message::factory()->assistant()->create(['spec_state' => SpecDraftState::Approved, 'spec_draft' => '# Antiga']);

    app(UpdateSpecDraft::class)->handle($pending, '# Spec revisada');
    app(UpdateSpecDraft::class)->handle($approved, '# Mudou');

    expect($pending->refresh()->spec_draft)->toBe('# Spec revisada')
        ->and($pending->spec_state)->toBe(SpecDraftState::Pending)
        ->and($approved->refresh()->spec_draft)->toBe('# Antiga');
});

it('refuses while the agent works, so a running revision cannot drop the edit', function (): void {
    $pending = Message::factory()->assistant()->create(['spec_state' => SpecDraftState::Pending, 'spec_draft' => '# Spec']);
    Message::factory()->for($pending->project)->assistant()->create(['status' => MessageStatus::Running]);

    expect(fn () => app(UpdateSpecDraft::class)->handle($pending, '# Outra'))->toThrow(GenerationInProgress::class);
    expect($pending->refresh()->spec_draft)->toBe('# Spec');
});
