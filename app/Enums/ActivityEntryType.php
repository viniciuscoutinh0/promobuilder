<?php

declare(strict_types=1);

namespace App\Enums;

enum ActivityEntryType: string
{
    case Thought = 'thought';
    case Text = 'text';
    case Tool = 'tool';
}
