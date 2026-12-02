<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The kinds of entry in an answer's activity (messages.activity).
 */
enum ActivityEntryType: string
{
    case Thought = 'thought';
    case Text = 'text';
    case Tool = 'tool';
}
