<?php

declare(strict_types=1);

namespace App\Exceptions\Visual;

use App\Enums\VisualRefusal;

/**
 * The builder could not read or change the element (not found, content built in code...).
 */
final class VisualEditUnsupported extends VisualEditException
{
    public function __construct(public readonly VisualRefusal $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function because(VisualRefusal $reason, string $message): self
    {
        return new self($reason, $message);
    }
}
