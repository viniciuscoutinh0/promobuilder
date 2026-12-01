<?php

declare(strict_types=1);

namespace App\Queries\Chat;

use App\Ai\Interview\Interview;
use App\Enums\MessageKind;
use App\Enums\MessageRole;
use App\Models\Message;

/**
 * What the agent may ask while answering a request (docs/design.md, "Entrevista e spec"):
 * - planning mode: rounds until Interview::MAX_ROUNDS, counted since the request that started it;
 * - a person's own request otherwise: one round;
 * - answers, fixes and building from the spec: none.
 */
final readonly class InterviewForRequestQuery
{
    public function handle(Message $request): Interview
    {
        if ($request->plan_mode && in_array($request->kind, [MessageKind::Prompt, MessageKind::Answers], true)) {
            $round = $this->roundsSinceStart($request) + 1;

            return new Interview(allowed: $round <= Interview::MAX_ROUNDS, planning: true, round: $round);
        }

        return new Interview(allowed: $request->kind === MessageKind::Prompt);
    }

    private function roundsSinceStart(Message $request): int
    {
        $start = $request->kind === MessageKind::Prompt
            ? $request->id
            : (int) $request->project->messages()
                ->where('id', '<', $request->id)
                ->where('role', MessageRole::User->value)
                ->where('kind', MessageKind::Prompt->value)
                ->max('id');

        return $request->project->messages()
            ->where('id', '>', $start)
            ->where('id', '<', $request->id)
            ->where('role', MessageRole::Assistant->value)
            ->whereNotNull('questions')
            ->count();
    }
}
