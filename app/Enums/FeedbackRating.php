<?php

declare(strict_types=1);

namespace App\Enums;

enum FeedbackRating: string
{
    case Up = 'up';
    case Down = 'down';
}
