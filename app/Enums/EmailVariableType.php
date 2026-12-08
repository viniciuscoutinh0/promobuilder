<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Type of a variable an email template declares (ADR 0012).
 */
enum EmailVariableType: string
{
    case String = 'string';
    case Number = 'number';
    /** An http(s) address: the only type a link or image address of a template may take. */
    case Url = 'url';

    /**
     * Longest value a variable takes, so one call cannot fill an email with whatever it wants.
     */
    public const int MAX_LENGTH = 2000;

    /**
     * What a value of this type is, for the message of a wrong one.
     */
    public function description(): string
    {
        return match ($this) {
            self::String => 'a text',
            self::Number => 'a number',
            self::Url => 'an http or https address',
        };
    }

    public function accepts(mixed $value): bool
    {
        return match ($this) {
            self::String => is_string($value) && mb_strlen($value) <= self::MAX_LENGTH,
            self::Number => (is_int($value) || is_float($value)) && is_finite((float) $value),
            self::Url => is_string($value) && mb_strlen($value) <= self::MAX_LENGTH
                && filter_var($value, FILTER_VALIDATE_URL) !== false
                && in_array(mb_strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true),
        };
    }
}
