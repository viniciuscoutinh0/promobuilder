<?php

declare(strict_types=1);

namespace App\Enums;

enum MessageKind: string
{
    case Prompt = 'prompt';
    case Autofix = 'autofix';
}
