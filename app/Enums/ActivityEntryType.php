<?php

declare(strict_types=1);

namespace App\Enums;

enum ActivityEntryType: string
{
    case Thought = 'thought';
    case Text = 'text';
    case Tool = 'tool';
    /** The end of a model call, with its tokens; for the admin's chat analysis, not shown in the chat. */
    case Step = 'step';
}
