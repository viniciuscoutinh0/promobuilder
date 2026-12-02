<?php

declare(strict_types=1);

use App\Actions\Chat\DiscardSpecDraft;
use App\Enums\SpecDraftState;
use App\Models\Message;

it('discards a pending draft and leaves the others alone', function (): void {
    $pending = Message::factory()->assistant()->create(['spec_state' => SpecDraftState::Pending, 'spec_draft' => '# Spec']);
    $approved = Message::factory()->assistant()->create(['spec_state' => SpecDraftState::Approved, 'spec_draft' => '# Spec']);

    app(DiscardSpecDraft::class)->handle($pending);
    app(DiscardSpecDraft::class)->handle($approved);

    expect($pending->refresh()->spec_state)->toBe(SpecDraftState::Discarded)
        ->and($approved->refresh()->spec_state)->toBe(SpecDraftState::Approved);
});
