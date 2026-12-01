<?php

declare(strict_types=1);

namespace App\Enums;

enum MessageKind: string
{
    case Prompt = 'prompt';
    case Autofix = 'autofix';
    // "Corrigir" on an error the preview reported (docs/design.md, 8f).
    case RuntimeFix = 'runtime_fix';
}
