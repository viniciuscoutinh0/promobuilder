<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How much a person knows about AI, as an assessment concludes it.
 */
enum AiLevel: string
{
    case Beginner = 'beginner';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';

    public function label(): string
    {
        return match ($this) {
            self::Beginner => 'Iniciante',
            self::Intermediate => 'Intermediário',
            self::Advanced => 'Avançado',
        };
    }

    /**
     * What the assessment agent looks for, in its own language.
     */
    public function description(): string
    {
        return match ($this) {
            self::Beginner => 'little or no use of AI tools, or only simple questions.',
            self::Intermediate => 'uses AI tools at work, writes reasonable prompts, but without technique or knowledge of the limits.',
            self::Advanced => 'structures prompts deliberately, knows the limits, automates or builds with AI.',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Beginner => 'sky',
            self::Intermediate => 'amber',
            self::Advanced => 'green',
        };
    }
}
