<?php

declare(strict_types=1);

namespace App\Exceptions\Emails;

use App\Enums\EmailVariableType;
use RuntimeException;

/**
 * The variables an app sent do not match the template it chose.
 */
final class InvalidEmailVariables extends RuntimeException
{
    /**
     * @param  list<string>  $names
     */
    public static function missing(string $template, array $names): self
    {
        return new self("Template \"{$template}\" needs the variables: ".implode(', ', $names).'.');
    }

    /**
     * @param  list<string>  $names
     */
    public static function unknown(string $template, array $names): self
    {
        return new self("Template \"{$template}\" does not declare the variables: ".implode(', ', $names).'.');
    }

    public static function wrongType(string $template, string $name, EmailVariableType $type): self
    {
        return new self("Variable \"{$name}\" of template \"{$template}\" must be {$type->description()}.");
    }
}
