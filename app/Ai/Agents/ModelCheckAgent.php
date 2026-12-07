<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Tools\ReportCheck;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;

/**
 * The smallest run the code agent depends on: one tool call and an answer (ADR 0009).
 */
#[MaxSteps(2)]
#[Timeout(60)]
final class ModelCheckAgent implements Agent, HasTools
{
    use Promptable;

    public function instructions(): string
    {
        return 'You are checking that this model can call tools. Call the '.ReportCheck::NAME.' tool with status "ok", then answer with the single word OK.';
    }

    public function tools(): iterable
    {
        return [new ReportCheck];
    }
}
