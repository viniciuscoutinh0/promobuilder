<?php

declare(strict_types=1);

namespace App\Rules;

use App\Services\Skills\PlatformSkills;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A catalog skill cannot take the name of a platform skill: load_skill would not know which one to load.
 */
final readonly class NotPlatformSkillName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (in_array($value, app(PlatformSkills::class)->names(), true)) {
            $fail('Este nome é de uma habilidade da plataforma.');
        }
    }
}
