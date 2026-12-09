<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a project is: an app or a presentation. Chosen when the project is created and fixed
 * afterwards; each kind has its own template, agent prompt and allowed packages (ADR 0014).
 */
enum ProjectKind: string
{
    case App = 'app';
    case Deck = 'deck';

    public function label(): string
    {
        return match ($this) {
            self::App => 'App',
            self::Deck => 'Apresentação',
        };
    }

    /**
     * Flux icon of the kind, shown on the project cards and on the new project screen.
     */
    public function icon(): string
    {
        return match ($this) {
            self::App => 'window',
            self::Deck => 'presentation-chart-bar',
        };
    }

    /**
     * Folder copied into every new project of this kind.
     */
    public function templatePath(): string
    {
        return (string) config("promobuilder.templates.{$this->value}");
    }
}
