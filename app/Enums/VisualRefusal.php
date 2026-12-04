<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why the builder cannot read or edit a picked element (.docker/builder/contract.json "visualRefusals").
 */
enum VisualRefusal: string
{
    case NotFound = 'not_found';
    case Unparsable = 'unparsable';
    /** Content or classes built in code, or classes the edit cannot write safely. */
    case Unsupported = 'unsupported';
}
