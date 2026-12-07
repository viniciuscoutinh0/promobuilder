<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

/**
 * Number fields are typed as text and take a number as the pages show it, 1.500 or 1 500 (Postel's Law).
 */
trait ReadsTypedNumbers
{
    /**
     * The typed number without its thousands separators, for the integer rule to check. Separators
     * that don't group thousands (1.5) stay, so the rule refuses the number instead of misreading it.
     */
    private function withoutThousands(string $typed): string
    {
        $typed = trim($typed);

        return preg_match('/^-?\d{1,3}([.\s]\d{3})+$/', $typed) === 1 ? (string) preg_replace('/[.\s]/', '', $typed) : $typed;
    }
}
