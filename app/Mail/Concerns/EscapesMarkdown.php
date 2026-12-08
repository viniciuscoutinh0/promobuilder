<?php

declare(strict_types=1);

namespace App\Mail\Concerns;

trait EscapesMarkdown
{
    /**
     * Names and errors come from people and providers: escaped so markdown in them stays text and
     * never becomes a link in a mail from the company sender.
     */
    private static function plain(string $text): string
    {
        return (string) preg_replace('/([\\\\`*_{}\[\]()#+\-.!|<>~])/', '\\\\$1', $text);
    }
}
