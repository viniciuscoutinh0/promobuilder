<?php

declare(strict_types=1);

namespace App\Rules;

use App\Ai\Skills\AgentSkills;
use App\Data\Agent\AgentSkillData;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A catalog skill cannot take the name of a platform skill: load_skill would not know which one to load.
 */
final readonly class NotPlatformSkillName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $names = array_map(fn (AgentSkillData $skill): string => $skill->name, app(AgentSkills::class)->all());

        if (in_array($value, $names, true)) {
            $fail(__('This name belongs to a platform skill.'));
        }
    }
}
