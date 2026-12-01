<?php

declare(strict_types=1);

namespace App\Ai\Prompts;

/**
 * Text from outside (build logs, preview errors) quoted into an agent prompt. Backtick runs are
 * broken up so the text cannot close the ``` block and pass itself off as instructions.
 */
final class QuotedBlock
{
    public static function neutralize(string $text): string
    {
        return (string) preg_replace('/`{3,}/', "'''", $text);
    }
}
