<?php

declare(strict_types=1);

namespace App\Actions\Chat;

use App\Enums\SpecDraftState;
use App\Exceptions\Chat\GenerationInProgress;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

/**
 * The person edits a pending spec draft before approving it. Only the draft changes (ADR 0006).
 */
final readonly class UpdateSpecDraft
{
    public function __construct(private EnsureProjectIdle $ensureProjectIdle) {}

    /**
     * Refused while the agent works: a running revision would replace the edit without a word.
     *
     * @throws GenerationInProgress
     */
    public function handle(Message $draft, string $spec): void
    {
        DB::transaction(function () use ($draft, $spec): void {
            $this->ensureProjectIdle->handle($draft->project()->firstOrFail());

            Message::query()
                ->whereKey($draft->id)
                ->where('spec_state', SpecDraftState::Pending->value)
                ->update(['spec_draft' => $spec]);
        });
    }
}
