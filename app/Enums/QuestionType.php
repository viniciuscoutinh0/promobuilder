<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How many options a question of the agent's interview takes (ADR 0005).
 */
enum QuestionType: string
{
    case Single = 'single';
    case Multiple = 'multiple';

    /**
     * How the agent's history names the type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Single => 'uma resposta',
            self::Multiple => 'várias respostas',
        };
    }

    /**
     * The questionnaire's hint above the options.
     */
    public function hint(): string
    {
        return match ($this) {
            self::Single => 'Escolha uma',
            self::Multiple => 'Escolha uma ou mais',
        };
    }
}
