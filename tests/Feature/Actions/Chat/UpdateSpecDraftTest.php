<?php

declare(strict_types=1);

use App\Actions\Chat\UpdateSpecDraft;
use App\Enums\SpecDraftState;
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
