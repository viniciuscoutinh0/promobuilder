<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * An email of the company: invitations and app roles only go to its domains (PROMOBUILDER_INVITE_DOMAINS).
 */
final readonly class CompanyEmail implements ValidationRule
{
    public static function matches(string $email): bool
    {
        $email = mb_strtolower(trim($email));

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && in_array(Str::afterLast($email, '@'), self::domains(), true);
    }

    /**
     * @return list<string>
     */
    public static function domains(): array
    {
        return config('promobuilder.invite_domains');
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::matches($value)) {
            $fail('Use an email of '.implode(', ', self::domains()).'.');
        }
    }
}
