<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\Skills\SkillPackageLimits;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A catalog skill reference path the .zip reader would also accept.
 */
final readonly class SkillReferencePath implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! SkillPackageLimits::isReferencePath($value)) {
            $fail('Use '.SkillPackageLimits::REFERENCE_PATH_FORMAT.'.');
        }
    }
}
