<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why a person gave an answer a thumbs down.
 */
enum FeedbackReason: string
{
    case NotWorking = 'not_working';
    case NotWhatIAsked = 'not_what_i_asked';
    case BadVisual = 'bad_visual';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::NotWorking => 'Não funcionou',
            self::NotWhatIAsked => 'Não fez o que pedi',
            self::BadVisual => 'Visual ruim',
            self::Other => 'Outro',
        };
    }

    /**
     * How the agent reads the reason in its instructions.
     */
    public function forAgent(): string
    {
        return match ($this) {
            self::NotWorking => 'it did not work',
            self::NotWhatIAsked => 'it did not do what was asked',
            self::BadVisual => 'the visual result was poor',
            self::Other => 'other',
        };
    }
}
