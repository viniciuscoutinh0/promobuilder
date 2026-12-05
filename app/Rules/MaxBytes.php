<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A text of at most this many bytes, as it is stored and as a .zip counts it: `max:` counts
 * characters, and a pt-BR accent takes two bytes.
 */
final readonly class MaxBytes implements ValidationRule
{
    public function __construct(private int $bytes) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && strlen($value) > $this->bytes) {
            $fail('O campo :attribute passa de '.intdiv($this->bytes, 1024).' KB.');
        }
    }
}
