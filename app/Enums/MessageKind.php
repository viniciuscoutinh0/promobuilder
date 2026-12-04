<?php

declare(strict_types=1);

namespace App\Enums;

enum MessageKind: string
{
    case Prompt = 'prompt';
    case Autofix = 'autofix';
    // "Corrigir" on an error the preview reported (docs/design.md, 8f).
    case RuntimeFix = 'runtime_fix';
    // A person's answers to a round of the agent's questions (docs/design.md, "Entrevista e spec").
    case Answers = 'answers';
    // "Gerar app" after an interview, or skipping the rest of it: build from SPEC.md, no questions.
    case BuildSpec = 'build_spec';
}
